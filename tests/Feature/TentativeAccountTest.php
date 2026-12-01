<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\CRM\Support\TentativeAccount;
use Illuminate\Support\Facades\DB;

/** Buildings mapped to a developer become its prepared properties, so onboarding leaves only the units. */
class TentativeAccountTest extends RentSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['crm_profile' => 'json', 'kind' => 'string', 'email' => 'string', 'phone' => 'string', 'crm_stage' => 'string', 'owner_id' => 'unsignedBigInteger'] as $col => $type) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('companies', $col)) {
                \Illuminate\Support\Facades\Schema::table('companies', fn (\Illuminate\Database\Schema\Blueprint $t) => $t->{$type}($col)->nullable());
            }
        }
    }

    public function test_buildings_mapped_to_a_developer_are_prepared_as_its_properties(): void
    {
        $dev = DB::table('companies')->insertGetId(['name' => 'Canaan Developers', 'lifecycle' => 'prospect', 'crm_profile' => json_encode(['segment' => 'Developer'])]);
        $b1 = DB::table('companies')->insertGetId(['name' => 'Apartment Block 5A0149, Narayan Road, Parklands', 'lifecycle' => 'prospect',
            'crm_profile' => json_encode(['segment' => 'Residential Building (site)', 'managed_by_company_id' => $dev, 'ward' => 'Parklands', 'county' => 'Nairobi'])]);
        $b2 = DB::table('companies')->insertGetId(['name' => 'Sunrise Court, Kileleshwa', 'lifecycle' => 'prospect',
            'crm_profile' => json_encode(['segment' => 'Residential Building (site)', 'site_contacts' => [['id' => $dev, 'name' => 'Canaan Developers']], 'ward' => 'Kileleshwa'])]);
        DB::table('companies')->insertGetId(['name' => 'Someone else', 'lifecycle' => 'prospect', 'crm_profile' => json_encode(['managed_by_company_id' => 999])]);

        $this->assertEqualsCanonicalizing([$b1, $b2], TentativeAccount::linkedBuildings($dev));
        $company = Company::withoutGlobalScopes()->find($dev);
        $this->assertSame(['added' => 2, 'total' => 2], TentativeAccount::prepare($company, [$b1, $b2], 'map links in the CRM'));
        $props = $company->fresh()->profile('prospect_properties');
        $this->assertSame(['Parklands block 1', 'Sunrise Court'], array_column($props, 'name'));
        $this->assertTrue($props[0]['tentative']);
        $this->assertSame(['added' => 0, 'total' => 2], TentativeAccount::prepare($company->fresh(), [$b1], 'again'), 'each building once');
        $this->artisan('crm:tentative-accounts --dry-run')->assertSuccessful();
    }
}
