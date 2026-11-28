<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * How a client pays (config/packages.php), both in KES per unit per month:
 *   build   (Jenga Yako): base price per unit (Msingi included) + a bundle (Kukua, Kamili, Jina Lako) and/or single
 *           modules, each a fixed KES per unit on top.
 *   all_in  (Kila Kitu): one of the old plans, everything included, at that plan's price per unit.
 * Saving switches the modules (Modules::set) and the fee follows from the next bill (UnitPricing::month). The account
 * manager is told about every change.
 *
 * State: companies.crm_profile.package = {mode, key, addons[], plan_id, changed_at, changed_by, history[]}. A company
 * that never chose keeps what it has today (every module, its base price) until it does.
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

    /** Kila Kitu tiers: the old plans, everything included. @return array<int, array{name: string, per_unit: float}> */
    public static function allInPlans(): array
    {
        if (! Schema::hasTable('subscription_plans')) {
            return [];
        }
        $q = DB::table('subscription_plans')->whereNotNull('price_per_unit')->where('price_per_unit', '>', 0);
        if (Schema::hasColumn('subscription_plans', 'is_active')) {
            $q->where('is_active', 1);
        }

        return $q->orderBy('price_per_unit')->get(['id', 'name', 'price_per_unit'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => ['name' => $p->name, 'per_unit' => (float) $p->price_per_unit]])->all();
    }

    /** KES per unit on top of the base for a bundle plus single modules. */
    public static function extra(string $key, array $addons): float
    {
        $pkg = self::all()[$key] ?? null;
        if (! $pkg) {
            return 0.0;
        }

        return (float) $pkg['per_unit'] + array_sum(array_map(fn ($m) => in_array($m, $pkg['modules'], true) ? 0 : (float) (self::addons()[$m] ?? 0), array_unique($addons)));
    }

    /**
     * @return array{mode: ?string, key: ?string, addons: array<string>, plan_id: ?int, plan: ?array, modules: array<string>, extra: float, chosen: bool}
     */
    public static function forCompany(int $companyId): array
    {
        $profile = json_decode((string) DB::table('companies')->where('id', $companyId)->value('crm_profile'), true) ?: [];
        $saved = (array) ($profile['package'] ?? []);
        $none = ['mode' => null, 'key' => null, 'addons' => [], 'plan_id' => null, 'plan' => null, 'modules' => Modules::paid(), 'extra' => 0.0, 'chosen' => false];
        if (($saved['mode'] ?? null) === 'all_in') {
            $plan = Schema::hasTable('subscription_plans') ? DB::table('subscription_plans')->where('id', (int) ($saved['plan_id'] ?? 0))->first(['id', 'name', 'price_per_unit']) : null;

            return $plan ? array_merge($none, ['mode' => 'all_in', 'plan_id' => (int) $plan->id, 'plan' => ['name' => $plan->name, 'per_unit' => (float) $plan->price_per_unit], 'chosen' => true]) : $none;
        }
        if (empty($saved['key']) || ! isset(self::all()[$saved['key']])) {
            return $none;
        }
        $addons = array_values(array_diff((array) ($saved['addons'] ?? []), self::all()[$saved['key']]['modules']));

        return array_merge($none, ['mode' => 'build', 'key' => $saved['key'], 'addons' => $addons,
            'modules' => array_values(array_unique(array_merge(self::all()[$saved['key']]['modules'], $addons))), 'extra' => self::extra($saved['key'], $addons), 'chosen' => true]);
    }

    /** The cheapest bundle plus single modules that gives these modules. @return array{key: string, addons: array<string>, extra: float} */
    public static function cheapest(array $modules): array
    {
        $best = null;
        foreach (self::all() as $key => $pkg) {
            $missing = array_values(array_diff($modules, $pkg['modules']));
            if (array_diff($missing, array_keys(self::addons()))) {
                continue;
            }
            $x = self::extra($key, $missing);
            if (! $best || $x < $best['extra']) {
                $best = ['key' => $key, 'addons' => $missing, 'extra' => $x];
            }
        }

        return $best ?? ['key' => 'white_label', 'addons' => [], 'extra' => (float) (self::all()['white_label']['per_unit'] ?? 90)];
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
            return config('packages.all_in.label', 'Kila Kitu').' ('.($s['plan']['name'] ?? '').', KES '.number_format((float) ($s['plan']['per_unit'] ?? 0)).' per unit)';
        }
        if (empty($s['key'])) {
            return 'every module (nothing chosen yet)';
        }

        return self::all()[$s['key']]['label'].($s['addons'] ? ' + '.implode(', ', array_map(fn ($m) => Modules::label($m), $s['addons'])) : '');
    }

    /** Save the choice: modules on or off now, the new fee from the next bill, the account manager told. */
    public static function save(Company $company, string $mode, ?string $key, array $addons, ?int $planId, ?int $userId): array
    {
        abort_unless(in_array($mode, ['build', 'all_in'], true), 422, 'Choose Jenga Yako or Kila Kitu.');
        if ($mode === 'all_in') {
            abort_unless($planId && isset(self::allInPlans()[$planId]), 422, 'Pick a Kila Kitu plan.');
            $modules = self::choosable();
            $record = ['mode' => 'all_in', 'plan_id' => $planId];
        } else {
            abort_unless($key && isset(self::all()[$key]), 422, 'Unknown bundle.');
            $addons = array_values(array_diff(array_intersect(array_unique($addons), array_keys(self::addons())), self::all()[$key]['modules']));
            $modules = array_values(array_unique(array_merge(self::all()[$key]['modules'], $addons)));
            $record = ['mode' => 'build', 'key' => $key, 'addons' => $addons];
        }
        $before = self::forCompany($company->id);
        $note = $mode === 'all_in' ? config('packages.all_in.label') : self::all()[$key]['label'];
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
            $history[] = array_intersect_key($before, array_flip(['mode', 'key', 'addons', 'plan_id'])) + ['until' => now()->toDateTimeString()];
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
        $text = $who.' changed how '.$company->name.' pays: from '.self::label($before).' to '.self::label($after)
            .($after['mode'] === 'build' && $after['extra'] > 0 ? ' (+KES '.number_format($after['extra']).' per unit on the base price)' : '').'. The new fee applies from the next bill.';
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
