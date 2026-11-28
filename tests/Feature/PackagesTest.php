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

    public function test_each_bundle_is_cheaper_than_its_modules_one_by_one_and_the_builder_finds_the_cheapest(): void
    {
        $p = Packages::all();
        foreach (['growth', 'complete', 'white_label'] as $key) {
            $extra = array_diff($p[$key]['modules'], $p['essentials']['modules']);
            $this->assertLessThan(array_sum(array_map(fn ($m) => Packages::addons()[$m], $extra)), $p[$key]['per_unit'], $key.' must beat buying its modules one by one');
        }
        $this->assertSame(['key' => 'essentials', 'addons' => ['gate'], 'extra' => 15.0], Packages::cheapest(array_merge($p['essentials']['modules'], ['gate'])));
        $this->assertSame('growth', Packages::cheapest($p['growth']['modules'])['key']);
        $this->assertSame('complete', Packages::cheapest(array_merge($p['growth']['modules'], ['gate', 'integrations']))['key'], 'two modules on Kukua cost more than Kamili');
        $this->assertSame('white_label', Packages::cheapest($p['white_label']['modules'])['key']);
    }

    public function test_jenga_yako_switches_the_modules_and_adds_kes_per_unit_to_the_next_bill(): void
    {
        Mail::fake();
        $company = Company::find($this->co);
        $before = UnitPricing::month($this->co, 100);
        $this->assertCount(1, $before['lines'], 'nothing chosen: base price only');

        Packages::save($company, 'build', 'growth', ['gate'], null, null);
        Modules::flush();
        $this->assertTrue(Modules::on($this->co, 'maintenance'));
        $this->assertTrue(Modules::on($this->co, 'gate'), 'the single module');
        $this->assertFalse(Modules::on($this->co, 'website'), 'not in Kukua');
        $now = Packages::forCompany($this->co);
        $this->assertSame(['build', 'growth', ['gate'], 45.0], [$now['mode'], $now['key'], $now['addons'], $now['extra']]);

        $month = UnitPricing::month($this->co, 100);
        $this->assertEqualsWithDelta($before['amount'] + 2 * 45, $month['amount'], 0.01, 'two units in use at +KES 45 each');
        $this->assertStringContainsString('Kukua + 1 module (KES 45 per unit)', end($month['lines'])['month']);
        $this->assertTrue(DB::table('crm_follow_ups')->where('company_id', $this->co)->where('title', 'like', 'Package changed:%')->exists());
    }

    public function test_kila_kitu_is_the_old_plan_price_with_everything(): void
    {
        Mail::fake();
        Schema::table('subscription_plans', fn (Blueprint $t) => [$t->decimal('price_per_unit', 10, 2)->nullable(), $t->boolean('is_active')->default(true)]);
        $planId = DB::table('subscription_plans')->insertGetId(['name' => 'Standard Residential', 'price_per_unit' => 60, 'is_active' => 1]);

        Packages::save(Company::find($this->co), 'all_in', null, [], $planId, null);
        Modules::flush();
        foreach (Packages::choosable() as $m) {
            $this->assertTrue(Modules::on($this->co, $m), $m.' is in Kila Kitu');
        }
        $month = UnitPricing::month($this->co, 100);
        $this->assertSame(60.0, $month['price'], 'the plan price replaces the base');
        $this->assertStringContainsString('Kila Kitu (Standard Residential)', $month['lines'][0]['month']);
        $this->assertCount(1, $month['lines'], 'no add-on lines in all-in');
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
}
