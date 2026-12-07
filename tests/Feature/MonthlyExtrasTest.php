<?php

namespace Tests\Feature;

use App\Support\MonthlyExtras;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** SMS above 5 per unit and AI users, billed on the 1st (App\Support\MonthlyExtras). */
class MonthlyExtrasTest extends RentSchemaTestCase
{
    private int $co;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('sms_logs');
        Schema::create('sms_logs', fn (Blueprint $t) => [$t->id(), $t->string('recipient_phone'), $t->text('message'), $t->string('status'), $t->unsignedBigInteger('campaign_id')->nullable(),
            $t->string('provider_message_id')->nullable(), $t->string('failure_reason')->nullable(), $t->json('meta')->nullable(), $t->timestamps()]);
        foreach (['subscription_plans', 'company_subscriptions', 'subscription_invoices'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('subscription_plans', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->timestamps()]);
        Schema::create('company_subscriptions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('plan_id'), $t->string('status'), $t->timestamps()]);
        Schema::create('subscription_invoices', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_subscription_id'), $t->string('invoice_number'), $t->decimal('amount', 10, 2),
            $t->string('currency')->default('KES'), $t->string('status')->default('pending'), $t->date('due_date'), $t->text('invoice_json')->nullable(), $t->timestamps()]);
        if (! Schema::hasColumn('companies', 'crm_profile')) {
            Schema::table('companies', fn (Blueprint $t) => $t->json('crm_profile')->nullable());
        }
        DB::table('subscription_plans')->insert(['name' => 'Plan']);
        config(['packages.sms.included_per_unit' => 5, 'packages.sms.extra_price' => 1.5, 'packages.ai_seat.price' => 2000]);
        $this->co = $this->company('Danaff', [['rent_amount' => 1], ['rent_amount' => 1]], automation: false)['company'];   // 2 units: 10 SMS included
    }

    private function sms(int $n, ?int $company, string $at = '2026-11-15 10:00', array $meta = []): void
    {
        for ($i = 0; $i < $n; $i++) {
            DB::table('sms_logs')->insert(['recipient_phone' => '0712000000', 'message' => 'Bill', 'status' => 'sent', 'meta' => json_encode(['company_id' => $company] + $meta), 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    public function test_sms_above_five_per_unit_and_ai_users_make_one_bill(): void
    {
        $this->sms(14, $this->co);                                   // 14 sent, 10 included: 4 extra
        $this->sms(3, $this->co, '2026-11-20 10:00', ['campaign' => 'SCHARGE SMS 2026-11-20']);   // our own CRM texts: not counted
        $this->sms(9, $this->co, '2026-12-02 10:00');                 // next month: not counted
        $this->sms(5, 999);                                          // another company
        $u = DB::table('users')->insertGetId(['name' => 'Accountant', 'email' => 'a@x.test', 'phone' => '0712', 'company_id' => $this->co]);
        DB::table('companies')->where('id', $this->co)->update(['crm_profile' => json_encode(['ai_seats' => [$u, 999999]])]);   // a seat for someone not in the company is ignored

        $nov = Carbon::parse('2026-11-01', 'Africa/Nairobi');
        $x = MonthlyExtras::forMonth($this->co, $nov);
        $this->assertSame([14, 10, 1], [$x['sms'], $x['included'], $x['seats']]);
        $this->assertSame(2006.0, $x['amount'], '4 × 1.50 + 1 × 2,000');
        $id = MonthlyExtras::issue($this->co, $nov);
        $this->assertNotNull($id);
        $this->assertNull(MonthlyExtras::issue($this->co, $nov), 'once per month');
        $inv = DB::table('subscription_invoices')->find($id);
        $this->assertSame(['INV-EXTRAS-202611-'.str_pad((string) $this->co, 4, '0', STR_PAD_LEFT), 2006.0], [$inv->invoice_number, (float) $inv->amount]);
        $this->assertCount(2, json_decode($inv->invoice_json, true)['lines']);
    }

    public function test_nothing_to_bill_within_the_allowance(): void
    {
        $this->sms(10, $this->co);
        $this->assertNull(MonthlyExtras::issue($this->co, Carbon::parse('2026-11-01', 'Africa/Nairobi')));
    }

    public function test_the_ai_assistant_needs_a_seat(): void
    {
        $u = \App\Models\User::find(DB::table('users')->insertGetId(['name' => 'Manager', 'email' => 'm@x.test', 'phone' => '0712', 'company_id' => $this->co]));
        $this->assertFalse(MonthlyExtras::hasSeat($u));
        DB::table('companies')->where('id', $this->co)->update(['crm_profile' => json_encode(['ai_seats' => [$u->id]])]);
        $this->assertTrue(MonthlyExtras::hasSeat($u));
        config(['packages.ai_seat.enabled' => false]);
        DB::table('companies')->where('id', $this->co)->update(['crm_profile' => json_encode([])]);
        $this->assertTrue(MonthlyExtras::hasSeat($u), 'seat billing switched off: open to all');
    }
}
