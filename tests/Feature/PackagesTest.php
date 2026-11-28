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

    public function test_each_package_is_cheaper_than_its_modules_one_by_one_and_the_builder_finds_the_cheapest(): void
    {
        $p = Packages::all();
        foreach (['growth', 'complete', 'white_label'] as $key) {
            $extra = array_diff($p[$key]['modules'], $p['essentials']['modules']);
            $this->assertLessThan(array_sum(array_map(fn ($m) => Packages::addons()[$m], $extra)), $p[$key]['uplift'], $key.' must beat buying its modules one by one');
        }
        $this->assertSame(['key' => 'essentials', 'addons' => ['gate'], 'uplift' => 15.0], Packages::cheapest(array_merge($p['essentials']['modules'], ['gate'])));
        $this->assertSame('growth', Packages::cheapest($p['growth']['modules'])['key']);
        $this->assertSame('complete', Packages::cheapest(array_merge($p['growth']['modules'], ['gate', 'integrations']))['key'], 'two add-ons on Growth cost more than Complete');
        $this->assertSame('white_label', Packages::cheapest($p['white_label']['modules'])['key'], 'White label beats Complete plus website and API');
    }

    public function test_saving_switches_the_modules_and_the_next_bill_carries_the_package(): void
    {
        Mail::fake();
        $company = Company::find($this->co);
        $before = UnitPricing::month($this->co, 100)['amount'];
        $this->assertCount(1, UnitPricing::month($this->co, 100)['lines'], 'no package chosen: no uplift line');

        Packages::save($company, 'growth', ['gate'], null);
        Modules::flush();
        $this->assertTrue(Modules::on($this->co, 'maintenance'));
        $this->assertTrue(Modules::on($this->co, 'gate'), 'the add-on');
        $this->assertFalse(Modules::on($this->co, 'website'), 'not in Growth');
        $this->assertSame(['key' => 'growth', 'addons' => ['gate'], 'uplift' => 40.0], array_intersect_key(Packages::forCompany($this->co), array_flip(['key', 'addons', 'uplift'])));

        $month = UnitPricing::month($this->co, 100);
        $this->assertEqualsWithDelta($before * 1.40, $month['amount'], 0.01);
        $this->assertStringContainsString('Growth + 1 add-on package (+40%)', end($month['lines'])['month']);
        $this->assertTrue(DB::table('crm_follow_ups')->where('company_id', $this->co)->where('title', 'like', 'Package changed:%')->exists(), 'the account manager sees it on the CRM thread');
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
        $this->actingAs($make('caretaker'))->post('/billing/package', ['modules' => ['rent_automation']])->assertForbidden();
        $this->actingAs($make('admin'))->post('/billing/package', ['modules' => Packages::all()['growth']['modules']])->assertRedirect(route('billing.index'));
        $this->assertSame('growth', Packages::forCompany($this->co)['key']);
    }
}
