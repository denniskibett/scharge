<?php

namespace App\Modules\CRM\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tentative accounts (owner, 1 Dec 2026): a developer, manager or agency whose buildings we have mapped gets its
 * properties prepared before it says yes, so onboarding leaves only the units. Nothing is created yet: the buildings go
 * into crm_profile.prospect_properties (what DemoOnboarding::setUp turns into the account's properties, matched through
 * PropertyRegistry so each building still exists once), and crm_profile.tentative_account says how many and from where.
 *
 * Buildings come from the map links already in the CRM (a building prospect whose managed_by_company_id is this company,
 * or that lists it in site_contacts) or from a list of building prospect ids (research links).
 */
class TentativeAccount
{
    /** Building prospects linked to this company on the map. @return int[] */
    public static function linkedBuildings(int $companyId): array
    {
        $q = DB::table('companies')->where('lifecycle', 'prospect')
            ->when(Schema::hasColumn('companies', 'deleted_at'), fn ($w) => $w->whereNull('deleted_at'));
        $managed = (clone $q)->where(fn ($w) => $w->where('crm_profile->managed_by_company_id', $companyId)->orWhere('crm_profile->managed_by_company_id', (string) $companyId))->pluck('id');
        $onSite = (clone $q)->where('crm_profile', 'like', '%"site_contacts"%')->where('crm_profile', 'like', '%'.$companyId.'%')->get(['id', 'crm_profile'])
            ->filter(fn ($b) => collect((array) (json_decode((string) $b->crm_profile, true)['site_contacts'] ?? []))->contains(fn ($c) => (int) ($c['id'] ?? 0) === $companyId))
            ->pluck('id');

        return $managed->merge($onSite)->map(fn ($i) => (int) $i)->unique()->values()->all();
    }

    /**
     * Prepare the company's properties from these building prospects (added once; names the client can change later).
     *
     * @return array{added: int, total: int}
     */
    public static function prepare(Company $company, array $buildingIds, string $source, bool $dry = false): array
    {
        $profile = $company->crm_profile ?? [];
        $list = (array) ($profile['prospect_properties'] ?? []);
        $have = collect($list)->pluck('building_id')->filter()->map(fn ($i) => (int) $i)->all();
        $added = 0;
        $n = count($list);
        foreach (DB::table('companies')->whereIn('id', $buildingIds)->get(['id', 'name', 'crm_profile']) as $b) {
            if (in_array((int) $b->id, $have, true)) {
                continue;
            }
            $p = json_decode((string) $b->crm_profile, true) ?: [];
            $area = $p['area'] ?? $p['ward'] ?? $p['sub_county'] ?? $p['city'] ?? null;
            $named = ! preg_match('/^(apartment block|residential building) [0-9a-f]{6}/i', (string) $b->name);
            $n++;
            $list[] = [
                'name' => $p['building_name'] ?? ($named ? \Illuminate\Support\Str::before((string) $b->name, ',') : trim(($area ?: 'Building').' block '.$n)),
                'location' => implode(', ', array_filter([$p['ward'] ?? null, $p['sub_county'] ?? null, $p['county'] ?? null])) ?: ($p['city'] ?? null),
                'units' => 0, 'building_id' => (int) $b->id, 'lat' => $p['lat'] ?? null, 'lng' => $p['lng'] ?? null, 'tentative' => true,
            ];
            $added++;
        }
        if (! $dry && $added) {
            $profile['prospect_properties'] = array_values($list);
            $profile['tentative_account'] = ['properties' => count($list), 'source' => $source, 'at' => now()->toDateTimeString()];
            $company->forceFill(['crm_profile' => $profile])->saveQuietly();
        }

        return ['added' => $added, 'total' => count($list)];
    }
}
