<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Support\Modules;
use App\Support\Packages;
use App\Support\UnitPricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Packages and the module builder: the cheapest way to get what you pick, modules switch, the fee follows from the next bill. */
class PackagesTest extends RentSchemaTestCase
{
    private int $co;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['company_modules', 'company_module_logs', 'company_subscriptions', 'subscription_plans'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('subscription_plans', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->text('features')->nullable(), $t->timestamps()]);
        Schema::create('company_subscriptions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('plan_id'), $t->string('status'), $t->timestamps()]);
        Schema::create('company_modules', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('module'), $t->boolean('enabled'),
            $t->timestamp('expires_at')->nullable(), $t->string('note')->nullable(), $t->unsignedBigInteger('changed_by')->nullable(), $t->timestamps(), $t->unique(['company_id', 'module'])]);
        Schema::create('company_module_logs', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('module'), $t->string('from_state')->nullable(),
            $t->string('to_state'), $t->timestamp('expires_at')->nullable(), $t->string('note')->nullable(), $t->unsignedBigInteger('user_id')->nullable(), $t->timestamp('created_at')->nullable()]);
        foreach (['crm_profile' => 'json', 'kind' => 'string', 'price_per_unit' => 'decimal'] as $col => $type) {
            if (! Schema::hasColumn('companies', $col)) {
                Schema::table('companies', fn (Blueprint $t) => $t->{$type}($col)->nullable());
            }
        }
        Modules::flush();
        $this->co = $this->company('Danaff', [['rent_amount' => 25000], ['rent_amount' => 25000]], automation: false)['company'];
    }

    public function test_bundles_look_cheap_but_kila_kitu_is_the_best_deal_for_everything(): void
    {
        $p = Packages::all();
        foreach (['growth', 'complete', 'white_label'] as $key) {
            $extra = array_diff($p[$key]['modules'], $p['essentials']['modules']);
            $this->assertLessThan(array_sum(array_map(fn ($m) => Packages::addons()[$m], $extra)), $p[$key]['per_unit'], $key.' must beat buying its modules one by one');
        }
        $this->assertLessThan($p['white_label']['per_unit'], Packages::allInPerUnit(), 'Kila Kitu beats Jina Lako for everything');
        $this->assertGreaterThan($p['complete']['per_unit'], Packages::allInPerUnit(), 'the bundles still look cheaper');
        $everything = Packages::choosable();
        $this->assertSame('all_in', Packages::cheapest($everything, 40)['mode'], 'everything: Kila Kitu wins');
        $this->assertSame('growth', Packages::cheapest($p['growth']['modules'], 40)['key']);
    }

    public function test_single_modules_have_a_minimum_per_business(): void
    {
        $small = Packages::fee('build', 'essentials', ['gate'], 10, 0);
        $this->assertSame(2000.0, $small['addons'], '10 units x KES 15 is under the KES 2,000 minimum');
        $this->assertTrue($small['addons_minimum']);
        $this->assertSame(6000.0, Packages::fee('build', 'essentials', ['gate'], 400, 0)['addons'], '400 units x KES 15 is over it');
        $ai = Packages::fee('build', 'essentials', ['assistant'], 10, 0);
        $this->assertSame([0.0, 0.0], [$ai['addons'], $ai['ai']], 'AI is no longer priced per unit: it is KES 2,000 per user (MonthlyExtras)');
        $this->assertSame(0.0, Packages::fee('build', 'complete', ['assistant'], 10, 0)['ai'], 'AI is in Kamili: no charge');
    }

    public function test_jenga_yako_switches_the_modules_and_the_next_bill_carries_bundle_and_modules(): void
    {
        Mail::fake();
        config(['packages.price_list.free_units' => 0, 'packages.price_list.minimum' => 0]); // two test units: look at the package lines alone
        $company = Company::find($this->co);
        $before = UnitPricing::month($this->co, 100);
        $this->assertCount(1, $before['lines'], 'nothing chosen: area price only');

        Packages::save($company, 'build', 'growth', ['gate'], null);
        Modules::flush();
        $this->assertTrue(Modules::on($this->co, 'maintenance'));
        $this->assertTrue(Modules::on($this->co, 'gate'), 'the single module');
        $this->assertFalse(Modules::on($this->co, 'website'), 'not in Kukua');

        $month = UnitPricing::month($this->co, 100);
        // 2 units: area 200 + Kukua 2 x 30 + gate 2 x 15 = 30, raised to the KES 2,000 minimum
        $this->assertEqualsWithDelta($before['amount'] + 60 + 2000, $month['amount'], 0.01);
        $this->assertStringContainsString('Kukua (KES 30 per unit)', $month['lines'][1]['month']);
        $this->assertStringContainsString('minimum KES 2,000', $month['lines'][2]['month']);
        $this->assertTrue(DB::table('crm_follow_ups')->where('company_id', $this->co)->where('title', 'like', 'Package changed:%')->exists());
    }

    public function test_kila_kitu_is_the_area_price_plus_60_with_everything(): void
    {
        Mail::fake();
        config(['packages.price_list.free_units' => 0, 'packages.price_list.minimum' => 0]);
        Packages::save(Company::find($this->co), 'all_in', null, [], null);
        Modules::flush();
        foreach (Packages::choosable() as $m) {
            $this->assertTrue(Modules::on($this->co, $m), $m.' is in Kila Kitu');
        }
        $month = UnitPricing::month($this->co, 100);
        $this->assertEqualsWithDelta(2 * 100 + 2 * 60, $month['amount'], 0.01);
        $this->assertStringContainsString('Kila Kitu: everything (KES 60 per unit)', $month['lines'][1]['month']);
    }

    public function test_only_the_admin_or_accountant_can_change_it(): void
    {
        Mail::fake();
        foreach (['admin', 'caretaker'] as $r) {
            DB::table('roles')->insertOrIgnore(['name' => $r, 'guard_name' => 'web']);
        }
        $make = function (string $role) {
            $id = DB::table('users')->insertGetId(['name' => 'U '.$role, 'email' => uniqid().'@example.test', 'company_id' => $this->co]);
            DB::table('model_has_roles')->insert(['role_id' => DB::table('roles')->where('name', $role)->value('id'), 'model_type' => \App\Models\User::class, 'model_id' => $id]);

            return \App\Models\User::find($id);
        };
        $this->actingAs($make('caretaker'))->post('/billing/package', ['mode' => 'build', 'modules' => ['rent_automation']])->assertForbidden();
        $this->actingAs($make('admin'))->post('/billing/package', ['mode' => 'build', 'modules' => Packages::all()['growth']['modules']])->assertRedirect(route('billing.index'));
        $this->assertSame('growth', Packages::forCompany($this->co)['key']);
    }

    public function test_volume_rates_free_small_accounts_and_a_minimum_per_account(): void
    {
        // Owner 7 Dec 2026: 15% off units 101-500, 25% off 501-1,000, 40% off above 1,000.
        // 200 units at KES 150: 100 at 15% off = 2,250 off
        $this->assertSame(2250.0, UnitPricing::volumeOff(200, 0, 150, 75));
        // 600 units at KES 40: 400 at 15% off (2,400) + 100 at 25% off (1,000) = 3,400 off
        $this->assertSame(3400.0, UnitPricing::volumeOff(600, 0, 40, 20));
        // 1,200 units at KES 40: 2,400 + 500 at 25% off (5,000) + 200 at 40% off (3,200) = 10,600 off
        $this->assertSame(10600.0, UnitPricing::volumeOff(1200, 0, 40, 20));
        $this->assertSame(0.0, UnitPricing::volumeOff(100, 0, 150, 75), 'no discount up to 100 units');

        $two = UnitPricing::month($this->co, 100);   // 2 units: free
        $this->assertSame(0.0, $two['amount']);
        $this->assertSame('Free for up to 5 units', end($two['lines'])['month']);

        config(['packages.price_list.free_units' => 1]);
        $min = UnitPricing::month($this->co, 100);   // 2 units x 100 = 200: lifted to the account minimum
        $this->assertSame(1000.0, $min['amount']);
        $this->assertStringContainsString('Minimum KES 1,000 a month per account', end($min['lines'])['month']);
    }
}
