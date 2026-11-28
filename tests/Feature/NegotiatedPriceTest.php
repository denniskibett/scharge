<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\CRM\Services\ContactService;
use App\Modules\CRM\Support\NegotiatedPrice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Room to negotiate with serious clients: up to 20% off at once, deeper with approval, billing price at Won. */
class NegotiatedPriceTest extends RentSchemaTestCase
{
    private int $co;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['crm_profile' => 'json', 'crm_stage' => 'string', 'price_per_unit' => 'decimal', 'is_active' => 'boolean'] as $col => $type) {
            if (! Schema::hasColumn('companies', $col)) {
                Schema::table('companies', fn (Blueprint $t) => $t->{$type}($col)->nullable());
            }
        }
        foreach (['sysadmin', 'account_manager'] as $r) {
            DB::table('roles')->insertOrIgnore(['name' => $r, 'guard_name' => 'web']);
        }
        foreach ([5 => 'account_manager', 6 => 'sysadmin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => 'U'.$id, 'email' => "u$id@example.test"]);
            DB::table('model_has_roles')->insert(['role_id' => DB::table('roles')->where('name', $role)->value('id'), 'model_type' => User::class, 'model_id' => $id]);
        }
        $this->co = DB::table('companies')->insertGetId(['name' => 'Jourdan Management Ltd', 'lifecycle' => 'prospect', 'owner_id' => 5, 'crm_stage' => 'contacted', 'crm_profile' => '{}']);
    }

    private function co(): Company
    {
        return Company::withoutGlobalScope('customers')->find($this->co);
    }

    public function test_only_serious_deals_and_the_account_manager_gives_up_to_twenty_percent(): void
    {
        $this->assertFalse(NegotiatedPrice::allowed($this->co()), 'Contacted is not serious yet');
        DB::table('companies')->where('id', $this->co)->update(['crm_stage' => 'proposal']);

        $s = NegotiatedPrice::propose($this->co(), 100, 80, 'Apartments, Lower-mid', '221 units', User::find(5));
        $this->assertSame(['agreed', 20.0], [$s['status'], $s['discount']]);
        $this->assertNull($this->co()->price_per_unit, 'nothing billed before Won');

        $deep = NegotiatedPrice::propose($this->co(), 100, 60, 'Apartments, Lower-mid', null, User::find(5));
        $this->assertSame('pending', $deep['status'], '40% off needs a sysadmin');
        NegotiatedPrice::approve($this->co(), User::find(6));
        $this->assertSame('approved', $this->co()->profile('negotiated.status'));
    }

    public function test_the_agreed_price_becomes_the_billing_price_at_won(): void
    {
        DB::table('companies')->where('id', $this->co)->update(['crm_stage' => 'negotiation']);
        NegotiatedPrice::propose($this->co(), 100, 85, 'Apartments, Lower-mid', null, User::find(5));
        app(ContactService::class)->setStage($this->co(), 'won', 5);

        $this->assertSame(85.0, (float) $this->co()->price_per_unit);
        $this->assertSame('applied', $this->co()->profile('negotiated.status'));
    }
}
