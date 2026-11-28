<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Packages and the module builder (config/packages.php). A client picks a package (Essentials, Growth, Complete,
 * White label) and may add modules on top; the builder shows the monthly fee for their own units at once and says
 * when a package would be cheaper. Saving switches the modules on or off (Modules::set) and the new fee applies from
 * the next bill (UnitPricing::month adds the package line). The account manager is told about every change.
 *
 * State: companies.crm_profile.package = {key, addons[], changed_at, changed_by, history[]}. A company that never
 * chose keeps what it has today (every module, no uplift) until it does.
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

    /** The modules a client can choose between (everything that is not core). */
    public static function choosable(): array
    {
        $offered = array_merge(array_keys(self::addons()), ...array_values(array_column(self::all(), 'modules')));

        return array_values(array_intersect(Modules::paid(), array_unique($offered)));
    }

    /** @return array{key: ?string, addons: array<string>, modules: array<string>, uplift: float, chosen: bool} */
    public static function forCompany(int $companyId): array
    {
        $profile = json_decode((string) DB::table('companies')->where('id', $companyId)->value('crm_profile'), true) ?: [];
        $saved = (array) ($profile['package'] ?? []);
        if (empty($saved['key']) || ! isset(self::all()[$saved['key']])) {
            return ['key' => null, 'addons' => [], 'modules' => Modules::paid(), 'uplift' => 0.0, 'chosen' => false];
        }
        $addons = array_values(array_diff((array) ($saved['addons'] ?? []), self::all()[$saved['key']]['modules']));

        return ['key' => $saved['key'], 'addons' => $addons, 'modules' => array_values(array_unique(array_merge(self::all()[$saved['key']]['modules'], $addons))),
            'uplift' => self::uplift($saved['key'], $addons), 'chosen' => true];
    }

    /** The % added to the base fee for a package plus add-ons. */
    public static function uplift(string $key, array $addons): float
    {
        $pkg = self::all()[$key] ?? null;
        if (! $pkg) {
            return 0.0;
        }
        $extra = array_sum(array_map(fn ($m) => in_array($m, $pkg['modules'], true) ? 0 : (float) (self::addons()[$m] ?? 0), array_unique($addons)));

        return (float) $pkg['uplift'] + $extra;
    }

    /**
     * The cheapest way to get these modules: a package alone, or a smaller package plus add-ons.
     *
     * @return array{key: string, addons: array<string>, uplift: float}
     */
    public static function cheapest(array $modules): array
    {
        $best = null;
        foreach (self::all() as $key => $pkg) {
            $missing = array_values(array_diff($modules, $pkg['modules']));
            if (array_diff($missing, array_keys(self::addons()))) {
                continue; // a module this package cannot add
            }
            $u = self::uplift($key, $missing);
            if (! $best || $u < $best['uplift']) {
                $best = ['key' => $key, 'addons' => $missing, 'uplift' => $u];
            }
        }

        return $best ?? ['key' => 'white_label', 'addons' => [], 'uplift' => (float) (self::all()['white_label']['uplift'] ?? 100)];
    }

    /** The package offered first to this kind of client. */
    public static function recommended(?Company $company): string
    {
        $kind = $company?->kind;
        $class = $company?->crm_profile['property_class'] ?? null;
        $key = match (true) {
            $class === 'Commercial' => 'commercial',
            in_array($company?->crm_profile['segment'] ?? null, ['Hotel / Serviced Accommodation'], true) => 'hotel',
            default => $kind ?: 'landlord',
        };

        return (string) (config('packages.recommended.'.$key) ?? config('packages.default', 'essentials'));
    }

    /** Save the client's choice: modules on or off now, the new fee from the next bill, their account manager told. */
    public static function save(Company $company, string $key, array $addons, ?int $userId): array
    {
        abort_unless(isset(self::all()[$key]), 422, 'Unknown package.');
        $addons = array_values(array_intersect(array_unique($addons), array_keys(self::addons())));
        $before = self::forCompany($company->id);
        $modules = array_values(array_unique(array_merge(self::all()[$key]['modules'], $addons)));

        foreach (self::choosable() as $m) {
            $want = in_array($m, $modules, true) ? 'on' : 'off';
            $states = Modules::states($company->id);
            if (($states[$m]['on'] ?? null) !== ($want === 'on') || ($states[$m]['source'] ?? '') !== 'override') {
                Modules::set($company->id, $m, $want, null, 'Package: '.self::all()[$key]['label'], $userId);
            }
        }
        $profile = $company->fresh()->crm_profile ?? [];
        $history = (array) ($profile['package']['history'] ?? []);
        if ($before['chosen']) {
            $history[] = ['key' => $before['key'], 'addons' => $before['addons'], 'until' => now()->toDateTimeString()];
        }
        $profile['package'] = ['key' => $key, 'addons' => array_values(array_diff($addons, self::all()[$key]['modules'])), 'changed_at' => now()->toDateTimeString(),
            'changed_by' => $userId, 'history' => array_slice($history, -20)];
        $company->forceFill(['crm_profile' => $profile])->saveQuietly();

        $after = self::forCompany($company->id);
        self::tell($company->fresh(), $before, $after, $userId);

        return $after;
    }

    private static function tell(Company $company, array $before, array $after, ?int $userId): void
    {
        $label = fn (array $s) => $s['key'] ? self::all()[$s['key']]['label'].($s['addons'] ? ' + '.implode(', ', array_map(fn ($m) => Modules::label($m), $s['addons'])) : '') : 'every module (no package chosen)';
        $who = $userId ? (DB::table('users')->where('id', $userId)->value('name') ?? 'Someone') : 'Someone';
        $text = $who.' changed the package from '.$label($before).' to '.$label($after).' (+'.rtrim(rtrim(number_format($after['uplift'], 1), '0'), '.').'% on the base fee). The new fee applies from the next bill.';
        app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note', 'Package changed: '.$label($after), $text, [], null, $userId);
        $manager = $company->owner_id ? \App\Models\User::find($company->owner_id) : null;
        if ($manager && $manager->mailboxes()) {
            try {
                Mail::raw($company->name.': '.$text."\n\n".rtrim((string) config('app.url'), '/').'/crm/companies/'.$company->id,
                    fn ($m) => $m->to($manager->mailboxes())->subject('Package changed: '.$company->name.' → '.$label($after)));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
