<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * How a client pays (config/packages.php), per unit per month on top of their area price:
 *   build   (Jenga Yako): a bundle (Msingi +0, Kukua +30, Kamili +50, Jina Lako +90 per unit) and/or single modules.
 *           Single modules (AI included) cost KES per unit with a minimum per business per month (addon_minimum).
 *   all_in  (Kila Kitu): everything, area price + KES 60 per unit; the original plan names label the matching tier.
 * Saving switches the modules (Modules::set) and the fee follows from the next bill (UnitPricing::month). The account
 * manager is told about every change.
 *
 * State: companies.crm_profile.package = {mode, key, addons[], changed_at, changed_by, history[]}. A company that never
 * chose keeps what it has today (every module, its area price) until it does.
 */
class Packages
{
    public static function all(): array
    {
        return (array) config('packages.packages', []);
    }

    public static function addons(): array
    {
        return (array) config('packages.addons', []);
    }

    public static function allInPerUnit(): float
    {
        return (float) config('packages.all_in.per_unit', 60);
    }

    public static function addonMinimum(): float
    {
        return (float) config('packages.addon_minimum', 2000);
    }

    public static function aiMinimum(): float
    {
        return (float) config('packages.ai_minimum', 500);
    }

    /** The modules a client can choose between (everything that is not core). */
    public static function choosable(): array
    {
        $offered = array_merge(array_keys(self::addons()), ...array_values(array_column(self::all(), 'modules')));

        return array_values(array_intersect(Modules::paid(), array_unique($offered)));
    }

    /** The original plan name for an area price (the Kila Kitu tier label), e.g. KES 40 = Economy Residential. */
    public static function tierName(float $areaPrice): ?string
    {
        if (! Schema::hasTable('subscription_plans') || ! Schema::hasColumn('subscription_plans', 'price_per_unit')) {
            return null;
        }

        return DB::table('subscription_plans')->where('price_per_unit', '<=', $areaPrice)->where('price_per_unit', '>', 0)
            ->orderByDesc('price_per_unit')->value('name');
    }

    /** KES per unit of single modules not in this bundle. */
    public static function addonPerUnit(string $key, array $addons): float
    {
        $pkg = self::all()[$key] ?? ['modules' => []];

        return (float) array_sum(array_map(fn ($m) => in_array($m, $pkg['modules'], true) ? 0 : (float) (self::addons()[$m] ?? 0), array_unique($addons)));
    }

    /**
     * What a choice adds to the area-price fee, in KES a month, for these units (vacant units at the vacant rate).
     *
     * Single modules have a minimum per business (addon_minimum); the AI assistant as a single module has its own,
     * lower minimum (ai_minimum) and is shown per unit.
     *
     * @return array{bundle: float, addons: float, addons_minimum: bool, ai: float, ai_minimum: bool, total: float}
     */
    public static function fee(string $mode, ?string $key, array $addons, int $inUse, int $vacant, float $vacantDiscount = 50): array
    {
        $weighted = $inUse + $vacant * (100 - $vacantDiscount) / 100;
        if ($mode === 'all_in') {
            $b = round($weighted * self::allInPerUnit(), 2);

            return ['bundle' => $b, 'addons' => 0.0, 'addons_minimum' => false, 'ai' => 0.0, 'ai_minimum' => false, 'total' => $b];
        }
        $bundle = round($weighted * (float) (self::all()[$key]['per_unit'] ?? 0), 2);
        $ai = in_array('assistant', $addons, true) && ! in_array('assistant', self::all()[$key]['modules'] ?? [], true);
        $per = self::addonPerUnit((string) $key, array_values(array_diff($addons, ['assistant'])));
        $raw = round($weighted * $per, 2);
        $add = $per > 0 ? max(self::addonMinimum(), $raw) : 0.0;
        $aiRaw = $ai ? round($weighted * (float) (self::addons()['assistant'] ?? 10), 2) : 0.0;
        $aiFee = $ai ? max(self::aiMinimum(), $aiRaw) : 0.0;

        return ['bundle' => $bundle, 'addons' => $add, 'addons_minimum' => $per > 0 && $raw < self::addonMinimum(),
            'ai' => $aiFee, 'ai_minimum' => $ai && $aiRaw < self::aiMinimum(), 'total' => $bundle + $add + $aiFee];
    }

    /**
     * @return array{mode: ?string, key: ?string, addons: array<string>, modules: array<string>, bundle_per_unit: float, addon_per_unit: float, chosen: bool}
     */
    public static function forCompany(int $companyId): array
    {
        $profile = json_decode((string) DB::table('companies')->where('id', $companyId)->value('crm_profile'), true) ?: [];
        $saved = (array) ($profile['package'] ?? []);
        $none = ['mode' => null, 'key' => null, 'addons' => [], 'modules' => Modules::paid(), 'bundle_per_unit' => 0.0, 'addon_per_unit' => 0.0, 'chosen' => false];
        if (($saved['mode'] ?? null) === 'all_in') {
            return array_merge($none, ['mode' => 'all_in', 'bundle_per_unit' => self::allInPerUnit(), 'chosen' => true]);
        }
        if (empty($saved['key']) || ! isset(self::all()[$saved['key']])) {
            return $none;
        }
        $addons = array_values(array_diff((array) ($saved['addons'] ?? []), self::all()[$saved['key']]['modules']));

        return array_merge($none, ['mode' => 'build', 'key' => $saved['key'], 'addons' => $addons,
            'modules' => array_values(array_unique(array_merge(self::all()[$saved['key']]['modules'], $addons))),
            'bundle_per_unit' => (float) self::all()[$saved['key']]['per_unit'], 'addon_per_unit' => self::addonPerUnit($saved['key'], $addons), 'chosen' => true]);
    }

    /** The cheapest way to get these modules for these units: a bundle plus single modules, or Kila Kitu. */
    public static function cheapest(array $modules, int $inUse, int $vacant = 0): array
    {
        $best = null;
        foreach (self::all() as $key => $pkg) {
            $missing = array_values(array_diff($modules, $pkg['modules']));
            if (array_diff($missing, array_keys(self::addons()))) {
                continue;
            }
            $f = self::fee('build', $key, $missing, $inUse, $vacant)['total'];
            if (! $best || $f < $best['fee']) {
                $best = ['mode' => 'build', 'key' => $key, 'addons' => $missing, 'fee' => $f];
            }
        }
        $all = self::fee('all_in', null, [], $inUse, $vacant)['total'];
        if (! $best || $all < $best['fee']) {
            $best = ['mode' => 'all_in', 'key' => null, 'addons' => [], 'fee' => $all];
        }

        return $best;
    }

    /** The bundle offered first to this kind of client. */
    public static function recommended(?Company $company): string
    {
        $class = $company?->crm_profile['property_class'] ?? null;
        $key = match (true) {
            $class === 'Commercial' => 'commercial',
            ($company?->crm_profile['segment'] ?? null) === 'Hotel / Serviced Accommodation' => 'hotel',
            default => $company?->kind ?: 'landlord',
        };

        return (string) (config('packages.recommended.'.$key) ?? config('packages.default', 'essentials'));
    }

    public static function label(array $s): string
    {
        if (($s['mode'] ?? null) === 'all_in') {
            return config('packages.all_in.label', 'Kila Kitu').' (everything, +KES '.number_format(self::allInPerUnit()).' a unit)';
        }
        if (empty($s['key'])) {
            return 'every module (nothing chosen yet)';
        }

        return self::all()[$s['key']]['label'].($s['addons'] ? ' + '.implode(', ', array_map(fn ($m) => Modules::label($m), $s['addons'])) : '');
    }

    /** Save the choice: modules on or off now, the new fee from the next bill, the account manager told. */
    public static function save(Company $company, string $mode, ?string $key, array $addons, ?int $userId): array
    {
        abort_unless(in_array($mode, ['build', 'all_in'], true), 422, 'Choose Jenga Yako or Kila Kitu.');
        if ($mode === 'all_in') {
            $modules = self::choosable();
            $record = ['mode' => 'all_in'];
            $note = config('packages.all_in.label');
        } else {
            abort_unless($key && isset(self::all()[$key]), 422, 'Unknown bundle.');
            $addons = array_values(array_diff(array_intersect(array_unique($addons), array_keys(self::addons())), self::all()[$key]['modules']));
            $modules = array_values(array_unique(array_merge(self::all()[$key]['modules'], $addons)));
            $record = ['mode' => 'build', 'key' => $key, 'addons' => $addons];
            $note = self::all()[$key]['label'];
        }
        $before = self::forCompany($company->id);
        foreach (self::choosable() as $m) {
            $want = in_array($m, $modules, true) ? 'on' : 'off';
            $st = Modules::states($company->id)[$m] ?? [];
            if (($st['on'] ?? null) !== ($want === 'on') || ($st['source'] ?? '') !== 'override') {
                Modules::set($company->id, $m, $want, null, 'Package: '.$note, $userId);
            }
        }
        $profile = $company->fresh()->crm_profile ?? [];
        $history = (array) ($profile['package']['history'] ?? []);
        if ($before['chosen']) {
            $history[] = array_intersect_key($before, array_flip(['mode', 'key', 'addons'])) + ['until' => now()->toDateTimeString()];
        }
        $profile['package'] = $record + ['changed_at' => now()->toDateTimeString(), 'changed_by' => $userId, 'history' => array_slice($history, -20)];
        $company->forceFill(['crm_profile' => $profile])->saveQuietly();

        $after = self::forCompany($company->id);
        self::tell($company->fresh(), $before, $after, $userId);

        return $after;
    }

    private static function tell(Company $company, array $before, array $after, ?int $userId): void
    {
        $who = $userId ? (DB::table('users')->where('id', $userId)->value('name') ?? 'Someone') : 'Someone';
        $text = $who.' changed how '.$company->name.' pays: from '.self::label($before).' to '.self::label($after).'. The new fee applies from the next bill.';
        app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note', 'Package changed: '.self::label($after), $text, [], null, $userId);
        $manager = $company->owner_id ? \App\Models\User::find($company->owner_id) : null;
        if ($manager && $manager->mailboxes()) {
            try {
                Mail::raw($text."\n\n".rtrim((string) config('app.url'), '/').'/crm/companies/'.$company->id,
                    fn ($m) => $m->to($manager->mailboxes())->subject('Package changed: '.$company->name.' → '.self::label($after)));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
