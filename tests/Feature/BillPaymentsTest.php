<?php

namespace Tests\Feature;

use App\Models\BillingPayment;
use App\Models\CompanyIntegration;
use App\Models\User;
use App\Services\Integrations;
use App\Services\Sharet\BillPayments;
use App\Services\Sharet\SharetPayouts;
use App\Support\BillingLock;
use App\Support\CompanyAccess;
use App\Support\Modules;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Companies pay scharge's bills from Billing: Sharet Pay or their scharge wallet (App\Services\Sharet\BillPayments). */
class BillPaymentsTest extends RentSchemaTestCase
{
    private int $co;

    private int $invoice;

    private array $sharetCalls = [];

    private bool $failPayouts = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bareLayout();
        foreach (['company_modules', 'company_module_logs', 'company_subscriptions', 'subscription_plans', 'subscription_invoices', 'billing_payments', 'sharet_payment_requests', 'sharet_sweeps', 'sharet_webhook_events'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('subscription_plans', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->text('features')->nullable(), $t->timestamps()]);
        Schema::create('company_subscriptions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('plan_id'), $t->string('status'), $t->timestamps()]);
        Schema::create('subscription_invoices', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_subscription_id'), $t->string('invoice_number'), $t->decimal('amount', 10, 2),
            $t->string('currency')->default('KES'), $t->string('status')->default('pending'), $t->string('payment_method')->nullable(), $t->string('payment_id')->nullable(),
            $t->date('due_date'), $t->timestamp('paid_at')->nullable(), $t->timestamps()]);
        Schema::create('company_modules', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('module'), $t->boolean('enabled'),
            $t->timestamp('expires_at')->nullable(), $t->string('note')->nullable(), $t->unsignedBigInteger('changed_by')->nullable(), $t->timestamps()]);
        Schema::create('company_module_logs', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('module'), $t->string('to_state'), $t->timestamp('created_at')->nullable()]);
        Schema::create('sharet_payment_requests', fn (Blueprint $t) => [$t->id(), $t->string('sharet_id')->unique(), $t->unsignedBigInteger('company_id')->nullable(), $t->unsignedBigInteger('invoice_id')->nullable(),
            $t->unsignedBigInteger('tenant_id')->nullable(), $t->string('environment')->default('test'), $t->string('mode')->default('rail'), $t->string('sharet_account')->nullable(),
            $t->decimal('amount', 12, 2), $t->json('lines')->nullable(), $t->string('status')->default('open'), $t->string('pay_url')->nullable(), $t->string('reference')->nullable(), $t->string('paid_via')->nullable(),
            $t->timestamp('paid_at')->nullable(), $t->timestamp('expires_at')->nullable(), $t->unsignedBigInteger('settled_payment_id')->nullable(), $t->unsignedBigInteger('sweep_id')->nullable(),
            $t->json('raw')->nullable(), $t->timestamps()]);
        Schema::create('sharet_sweeps', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('slot'), $t->unsignedInteger('requests_count')->default(0),
            $t->decimal('gross', 12, 2)->default(0), $t->decimal('fee', 12, 2)->default(0), $t->decimal('net', 12, 2)->default(0), $t->json('destination')->nullable(),
            $t->string('status')->default('pending'), $t->string('sharet_payment_id')->nullable(), $t->string('failure')->nullable(), $t->timestamps(), $t->unique(['company_id', 'slot'])]);
        Schema::create('sharet_webhook_events', fn (Blueprint $t) => [$t->id(), $t->string('event_id')->unique(), $t->string('type'), $t->longText('payload')->nullable(), $t->timestamp('processed_at')->nullable(), $t->timestamps()]);
        // Same columns as database/schema/2026_11_20_billing_payments.sql.
        Schema::create('billing_payments', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('subscription_invoice_id'), $t->string('method'),
            $t->decimal('amount', 12, 2), $t->string('currency')->default('KES'), $t->string('status')->default('open'), $t->string('environment')->default('test'),
            $t->string('sharet_id')->nullable()->unique(), $t->string('sharet_transaction')->nullable(), $t->string('pay_url')->nullable(), $t->string('paid_via')->nullable(),
            $t->unsignedBigInteger('sweep_id')->nullable(), $t->unsignedBigInteger('user_id')->nullable(), $t->timestamp('paid_at')->nullable(), $t->timestamp('expires_at')->nullable(),
            $t->json('raw')->nullable(), $t->timestamps()]);

        foreach (['payout_accounts', 'payout_routes', 'property_settlement', 'sharet_sweep_lines'] as $t) {
            Schema::dropIfExists($t);
        }
        // Same columns as database/schema/2026_11_30_property_settlement.sql.
        Schema::create('payout_accounts', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->string('label'), $t->string('type'), $t->string('phone')->nullable(),
            $t->string('paybill')->nullable(), $t->string('account')->nullable(), $t->string('till')->nullable(), $t->string('bank')->nullable(), $t->string('bank_account')->nullable(),
            $t->string('sharet_account')->nullable(), $t->boolean('is_active')->default(true), $t->unsignedBigInteger('created_by')->nullable(), $t->timestamps()]);
        Schema::create('payout_routes', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('property_id')->nullable(), $t->string('charge'),
            $t->unsignedBigInteger('payout_account_id'), $t->timestamps()]);
        Schema::create('property_settlement', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('property_id')->unique(), $t->string('pricing')->nullable(),
            $t->unsignedBigInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('sharet_sweep_lines', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('sweep_id'), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('payout_account_id')->nullable(),
            $t->string('label')->nullable(), $t->json('charges')->nullable(), $t->decimal('gross', 12, 2)->default(0), $t->decimal('fee', 12, 2)->default(0), $t->decimal('deducted', 12, 2)->default(0),
            $t->decimal('net', 12, 2)->default(0), $t->json('destination')->nullable(), $t->string('status')->default('pending'), $t->unsignedInteger('attempts')->default(0),
            $t->string('sharet_payment_id')->nullable(), $t->string('failure')->nullable(), $t->timestamps()]);
        \App\Services\SettlementRoutes::flush();
        Schema::dropIfExists('unit_fee_charges');
        Schema::create('unit_fee_charges', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('unit_id'), $t->char('month', 7), $t->decimal('amount', 12, 2),
            $t->unsignedBigInteger('sweep_id')->nullable(), $t->timestamps(), $t->unique(['unit_id', 'month'])]);
        foreach (['rent_advances', 'rent_advance_repayments'] as $t) {
            Schema::dropIfExists($t);
        }
        // Same columns as database/schema/2026_11_28_rent_advances.sql.
        Schema::create('rent_advances', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id'), $t->decimal('amount', 12, 2), $t->decimal('rate_monthly', 5, 2), $t->unsignedTinyInteger('term_months'),
            $t->decimal('interest', 12, 2), $t->decimal('total', 12, 2), $t->decimal('instalment', 12, 2), $t->decimal('repaid', 12, 2)->default(0), $t->string('status')->default('requested'),
            $t->decimal('limit_at_request', 12, 2)->nullable(), $t->json('basis')->nullable(), $t->unsignedBigInteger('requested_by')->nullable(), $t->unsignedBigInteger('decided_by')->nullable(),
            $t->timestamp('decided_at')->nullable(), $t->string('decline_reason')->nullable(), $t->timestamp('disbursed_at')->nullable(), $t->string('disbursed_ref')->nullable(),
            $t->timestamp('repaid_at')->nullable(), $t->timestamps()]);
        Schema::create('rent_advance_repayments', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('rent_advance_id'), $t->unsignedBigInteger('company_id'), $t->unsignedBigInteger('sweep_id')->nullable(), $t->decimal('amount', 12, 2), $t->timestamps()]);

        config(['billing.lock_enabled' => true, 'billing.lock_from' => null]);
        CompanyIntegration::create(['company_id' => null, 'provider' => 'sharet', 'enabled' => true,
            'credentials' => ['api_key' => 'sk_test_abc', 'base_url' => 'https://sharet.example.test/api/v1', 'webhook_secret' => 'whsec_test', 'fee_percent' => 2.5, 'sweep_minimum' => 100]]);
        Integrations::forgetInstalled();
        Integrations::forget(null, 'sharet');

        $this->co = $this->company('Danaff', [['rent_amount' => 25000]], automation: false)['company'];
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'Plan']);
        $sub = DB::table('company_subscriptions')->insertGetId(['company_id' => $this->co, 'plan_id' => $plan, 'status' => 'active']);
        $this->invoice = DB::table('subscription_invoices')->insertGetId(['company_subscription_id' => $sub, 'invoice_number' => 'SCH-0001',
            'amount' => 6760, 'due_date' => now()->subDay()->toDateString()]);

        config(['settlement.charges.enabled' => false]);   // these tests cover the flat fee; the payout charge has its own tests
        config(['settlement.processing.enabled' => false]);   // collection pricing has its own tests
        Http::fake(['sharet.example.test/*' => function ($request) {
            $this->sharetCalls[] = $request;
            if (str_ends_with($request->url(), '/connect/links')) {
                return Http::response(['id' => 'conn_1', 'url' => 'https://sharet.example.test/connect/tok_1'], 201);
            }
            if (str_contains($request->url(), '/connect/accounts')) {
                return Http::response(['data' => [['id' => 'conn_1', 'account' => ['sharet_id' => 'SH-777']]]]);
            }
            if (str_ends_with($request->url(), '/quotes')) {   // Sharet's quote: a flat KES 95 to send any amount in these tests
                return Http::response(['amount' => $request->data()['amount'], 'total' => number_format((float) $request->data()['amount'] + 95, 2, '.', ''), 'fee' => '82.00']);
            }
            if (str_ends_with($request->url(), '/payment-requests')) {
                return Http::response(['id' => 'pr_'.count($this->sharetCalls), 'status' => 'open', 'environment' => 'test',
                    'pay_url' => 'https://sharet.example.test/pay/pr_'.count($this->sharetCalls), 'expires_at' => now()->addDay()->toIso8601String()], 201);
            }
            if (str_ends_with($request->url(), '/payments')) {
                return $this->failPayouts ? Http::response(['title' => 'Insufficient float'], 422) : Http::response(['id' => 'pay_1', 'status' => 'paid']);
            }

            return Http::response(['status' => 'cancelled']);
        }]);
        Route::middleware('web')->get('/rent/probe', fn () => 'rent page');
        $this->fresh();
    }

    private function fresh(): void
    {
        BillingLock::flush();
        Modules::flush();
    }

    private function user(?int $companyId, string $role): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'U '.$role, 'email' => uniqid().'@example.test', 'phone' => '0712345678', 'company_id' => $companyId]);
        $roleId = DB::table('roles')->where('name', $role)->value('id') ?? DB::table('roles')->insertGetId(['name' => $role, 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id]);
        CompanyAccess::flush();

        return User::find($id);
    }

    /** Rent paid into scharge's Sharet wallet for this company (rail mode), not yet paid out. */
    private function collected(float $amount, ?int $companyId = null): void
    {
        DB::table('sharet_payment_requests')->insert(['sharet_id' => uniqid('pr_rent_'), 'company_id' => $companyId ?? $this->co, 'environment' => 'test', 'mode' => 'rail',
            'amount' => $amount, 'status' => 'paid', 'reference' => 'Invoice #1', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function webhook(array $event)
    {
        auth()->logout();   // Sharet calls with no session
        $raw = json_encode($event);
        $t = time();

        return $this->call('POST', '/webhooks/sharet', [], [], [], ['HTTP_SHARET_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$raw, 'whsec_test'), 'CONTENT_TYPE' => 'application/json'], $raw);
    }

    public function test_owner_pays_with_sharet_pay_and_the_company_unlocks(): void
    {
        $admin = $this->user($this->co, 'admin');
        $this->actingAs($admin)->get('/rent/probe')->assertRedirect('/billing');
        $this->actingAs($admin)->get('/billing')->assertOk()->assertSee('Pay with Sharet Pay')->assertDontSee('Cloud9');

        $this->actingAs($admin)->post("/billing/{$this->invoice}/pay/sharet", ['phone' => '0722000111'])->assertRedirect('https://sharet.example.test/pay/pr_1');
        $body = $this->sharetCalls[0]->data();
        $this->assertSame('6760.00', $body['amount']);
        $this->assertSame((string) $this->invoice, $body['metadata']['scharge_bill']);
        $this->assertSame('0722000111', $body['payer']['phone']);
        $this->assertFalse($this->sharetCalls[0]->hasHeader('Sharet-Account'));   // scharge's own account
        $this->assertNotEmpty($this->sharetCalls[0]->header('Idempotency-Key'));

        // Clicking again reuses the open link.
        $this->actingAs($admin)->post("/billing/{$this->invoice}/pay/sharet")->assertRedirect('https://sharet.example.test/pay/pr_1');
        $this->assertCount(1, $this->sharetCalls);

        $paid = ['id' => 'pr_1', 'status' => 'paid', 'paid_via' => 'mpesa', 'paid_at' => now()->toIso8601String(), 'transaction_id' => 'SHD1CCFAF6'];
        $this->webhook(['id' => 'evt_1', 'type' => 'payment_request.paid', 'data' => $paid])->assertOk();
        $this->webhook(['id' => 'evt_2', 'type' => 'payment_request.paid', 'data' => $paid])->assertOk();   // a second event changes nothing

        $bill = DB::table('subscription_invoices')->find($this->invoice);
        $this->assertSame('paid', $bill->status);
        $this->assertNotNull($bill->paid_at);
        $this->assertSame('sharet_pay', $bill->payment_method);
        $this->assertSame('SHD1CCFAF6', $bill->payment_id);
        $this->assertSame(1, BillingPayment::where('status', 'paid')->count());

        $this->fresh();
        $this->actingAs($admin)->get('/rent/probe')->assertOk()->assertSee('rent page');
        $this->actingAs($admin)->get('/billing')->assertSee('scharge bill SCH-0001 paid with Sharet Pay');
    }

    public function test_owner_pays_from_the_wallet_less_fees_and_the_payout_takes_the_rest(): void
    {
        $this->collected(10000);
        $accountant = $this->user($this->co, 'accountant');
        // 10,000 collected, 2.5% fee = 250 → 9,750 available.
        $this->assertSame(9750.0, BillPayments::wallet($this->co)['available']);
        $this->actingAs($accountant)->get('/billing')->assertSee('/pay/wallet')->assertSee('KES 9,750');

        $this->actingAs($accountant)->post("/billing/{$this->invoice}/pay/wallet")->assertRedirect('/billing');
        $this->assertSame('paid', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'));
        $this->assertSame('wallet', DB::table('subscription_invoices')->where('id', $this->invoice)->value('payment_method'));
        $this->assertSame(2990.0, BillPayments::wallet($this->co)['available']);
        $this->fresh();
        $this->actingAs($accountant)->get('/rent/probe')->assertOk();
        $this->actingAs($accountant)->get('/billing')->assertSee('scharge bill SCH-0001 paid from wallet')->assertSee('Rent collected');

        // The payout sends what is left (10,000 − 250 fee − 6,760 bill) to the company's M-Pesa.
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'sharet_payouts', 'enabled' => true, 'credentials' => ['mode' => 'rail', 'payout_type' => 'mpesa', 'phone' => '0712345678']]);
        Integrations::forget($this->co, 'sharet_payouts');
        $result = app(SharetPayouts::class)->sweep('2026-11-20T08');
        $this->assertSame('paid', $result[0]['status']);
        $this->assertSame('2990.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertNotNull(BillingPayment::first()->sweep_id);
        $this->assertSame(0.0, BillPayments::wallet($this->co)['available']);
    }

    public function test_wallet_needs_enough_balance_and_only_payers_can_pay(): void
    {
        $this->collected(5000);
        $admin = $this->user($this->co, 'admin');
        $this->actingAs($admin)->get('/billing')->assertSee('/pay/sharet')->assertDontSee('/pay/wallet');
        $this->actingAs($admin)->from('/billing')->post("/billing/{$this->invoice}/pay/wallet")->assertRedirect('/billing')->assertSessionHas('error');
        $this->assertSame('pending', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'));

        $this->actingAs($this->user($this->co, 'property_manager'))->post("/billing/{$this->invoice}/pay/sharet")->assertForbidden();

        // Another company's bill is not found.
        $other = $this->company('Other', [['rent_amount' => 1000]], automation: false)['company'];
        $this->collected(50000, $other);
        $this->actingAs($this->user($other, 'admin'))->from('/billing')->post("/billing/{$this->invoice}/pay/wallet")->assertSessionHas('error', 'Bill not found.');
        $this->assertSame('pending', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'));
    }

    public function test_a_failed_payout_gives_the_wallet_payment_back_to_the_next_sweep(): void
    {
        $this->collected(10000);
        app(BillPayments::class)->payFromWallet($this->co, $this->invoice);
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'sharet_payouts', 'enabled' => true, 'credentials' => ['mode' => 'rail', 'payout_type' => 'mpesa', 'phone' => '0712345678']]);
        Integrations::forget($this->co, 'sharet_payouts');
        $this->failPayouts = true;
        app(SharetPayouts::class)->sweep('2026-11-20T08');
        $this->assertNull(BillingPayment::first()->sweep_id);
        $this->assertSame(2990.0, BillPayments::wallet($this->co)['available']);
    }

    private function payoutTo(): void
    {
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'sharet_payouts', 'enabled' => true, 'credentials' => ['mode' => 'rail', 'payout_type' => 'mpesa', 'phone' => '0712345678']]);
        Integrations::forget($this->co, 'sharet_payouts');
    }

    public function test_the_sweep_takes_the_unpaid_bill_from_collections_and_settles_the_rest(): void
    {
        Mail::fake();
        $this->collected(10000);
        $this->payoutTo();
        $result = app(SharetPayouts::class)->sweep('2026-11-20T10');

        $this->assertSame('paid', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'), 'the bill came off collections');
        $this->assertTrue((bool) (BillingPayment::first()->raw['auto'] ?? false));
        // 10,000 - 250 fee - 6,760 bill = 2,990 settled
        $this->assertSame('2990.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame('paid', $result[0]['status']);
        $this->assertSame(0.0, BillPayments::wallet($this->co)['available']);
    }

    public function test_a_small_collection_part_pays_the_bill_and_the_next_one_finishes_it(): void
    {
        Mail::fake();
        $this->payoutTo();
        $this->collected(3000);   // 3,000 - 75 fee = 2,925 goes to the bill, nothing to pay out
        $first = app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame([0.0, 'paid'], [$first[0]['net'], $first[0]['status']]);
        $this->assertSame('pending', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'), 'still 3,835 to go');
        $this->assertCount(0, collect($this->sharetCalls)->filter(fn ($r) => str_ends_with($r->url(), '/payments')), 'no payout');

        $this->collected(10000);  // 10,000 - 250 = 9,750: 3,835 finishes the bill, 5,915 settled
        app(SharetPayouts::class)->sweep('2026-11-20T12');
        $this->assertSame('paid', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'));
        $this->assertSame('5915.00', collect($this->sharetCalls)->last()->data()['amount']);
    }

    public function test_each_settlement_carries_sharets_real_cost_plus_fifty_percent(): void
    {
        Mail::fake();
        config(['settlement.charges.enabled' => true]);
        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid']);
        $this->collected(10000);
        $this->assertSame(10000.0, BillPayments::wallet($this->co)['available'], 'no fee on the collections themselves');
        $this->payoutTo();
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // Sharet charges 95 to send it; + 50% = 142.50, rounded up to 143. 10,000 - 143 = 9,857 settled.
        $this->assertSame('9857.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame('143.00', (string) \App\Models\SharetSweep::first()->fee);
    }

    public function test_a_sharet_business_account_pays_half_the_charge(): void
    {
        Mail::fake();
        config(['settlement.charges.enabled' => true]);
        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid']);
        $this->collected(10000);
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'sharet_payouts', 'enabled' => true, 'credentials' => ['mode' => 'rail', 'payout_type' => 'sharet', 'sharet_account' => 'SH-12345']]);
        Integrations::forget($this->co, 'sharet_payouts');
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // half of 142.50 = 71.25, rounded up to 72. 10,000 - 72 = 9,928 to SH-12345.
        $payout = collect($this->sharetCalls)->last()->data();
        $this->assertSame(['9928.00', 'sharet', 'SH-12345'], [$payout['amount'], $payout['to']['type'], $payout['to']['sharet_id']]);
    }

    public function test_settle_now_sends_what_is_available_at_once(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid']);
        $this->collected(10000);
        $this->payoutTo();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-30 10:00:00', 'Africa/Nairobi'));   // a Monday
        $this->actingAs($this->user($this->co, 'admin'))->from('/billing')->post('/billing/settle-now')->assertRedirect('/billing')->assertSessionHas('success');
        $this->assertSame('9750.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->actingAs($this->user($this->co, 'property_manager'))->post('/billing/settle-now')->assertForbidden();
    }

    public function test_everyone_but_white_label_collects_on_scharge_rails_once_switched_on(): void
    {
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'mpesa_daraja', 'enabled' => true, 'credentials' => ['consumer_key' => 'k', 'consumer_secret' => 's', 'shortcode' => '123456', 'passkey' => 'p']]);
        Integrations::forget($this->co, 'mpesa_daraja');
        if (! Integrations::daraja($this->co)) {
            $this->markTestSkipped('Daraja row shape differs in this schema');
        }
        $this->assertTrue(\App\Services\Settlement::collectsOwn($this->co), 'switch off: own Paybill as today');
        config(['settlement.rails_for_all' => true]);
        $this->assertFalse(\App\Services\Settlement::collectsOwn($this->co), 'switched on: scharge rails');
    }

    public function test_settle_now_only_inside_settlement_hours(): void
    {
        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid']);
        $this->collected(10000);
        $this->payoutTo();
        $admin = $this->user($this->co, 'admin');
        foreach (['2026-11-29 10:00:00' => 'Sunday', '2026-11-28 13:00:00' => 'Saturday afternoon', '2026-11-30 17:30:00' => 'Monday evening', '2026-11-30 07:45:00' => 'Monday early'] as $when => $what) {
            \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse($when, 'Africa/Nairobi'));
            $this->actingAs($admin)->from('/billing')->post('/billing/settle-now')->assertSessionHas('error');
        }
        $this->assertCount(0, collect($this->sharetCalls)->filter(fn ($r) => str_ends_with($r->url(), '/payments')), 'nothing settled outside hours');
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-28 11:00:00', 'Africa/Nairobi'));   // Saturday morning
        $this->actingAs($admin)->from('/billing')->post('/billing/settle-now')->assertSessionHas('success');
    }

    public function test_the_sharet_pay_business_account_is_for_sending_abroad_and_rent_still_settles_to_their_rails(): void
    {
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'sharet_payouts', 'enabled' => true, 'credentials' => ['mode' => 'rail', 'payout_type' => 'mpesa', 'phone' => '0712345678']]);
        $admin = $this->user($this->co, 'admin');
        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid']);   // an overdue bill would lock the company
        \App\Support\BillingLock::flush();
        $this->actingAs($admin)->post('/sharet/business')->assertRedirect('https://sharet.example.test/connect/tok_1');
        $row = CompanyIntegration::where('company_id', $this->co)->where('provider', 'sharet_payouts')->first();
        $this->assertSame(['business', 'pending', 'rail'], [$row->get('connection_purpose'), $row->get('connection_status'), $row->get('mode')]);

        // Sharet sends them back after they approve
        $this->actingAs($admin)->get(route('integrations.connected', ['company' => $this->co, 'purpose' => 'business', 'status' => 'active', 'connection' => 'conn_1']));
        $row = $row->fresh();
        $this->assertSame(['SH-777', 'active', 'rail', 'mpesa'], [$row->get('sharet_account'), $row->get('connection_status'), $row->get('mode'), $row->get('payout_type')], 'rent keeps settling to their M-Pesa');
        $this->assertTrue(\App\Services\Sharet\SharetBusiness::status($this->co)['connected']);
    }

    /** Paid rail collections in each of the last $months full months. */
    private function history(int $months, float $each): void
    {
        for ($k = 1; $k <= $months; $k++) {
            $at = now('Africa/Nairobi')->startOfMonth()->subMonthsNoOverflow($k)->addDays(5)->utc();
            DB::table('sharet_payment_requests')->insert(['sharet_id' => uniqid('pr_old_'), 'company_id' => $this->co, 'environment' => 'test', 'mode' => 'rail',
                'amount' => $each, 'status' => 'paid', 'paid_at' => $at, 'sweep_id' => 1, 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    private function disbursedAdvance(float $amount, int $monthsAgo): int
    {
        $q = \App\Services\RentAdvance::quote($amount);

        return DB::table('rent_advances')->insertGetId(['company_id' => $this->co, 'amount' => $amount, 'rate_monthly' => $q['rate'], 'term_months' => $q['term'], 'interest' => $q['interest'],
            'total' => $q['total'], 'instalment' => $q['instalment'], 'status' => 'disbursed', 'disbursed_at' => now()->subMonthsNoOverflow($monthsAgo)->subDay(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_rent_advance_costs_nine_percent_a_month_simple_on_the_principal(): void
    {
        $q = \App\Services\RentAdvance::quote(100000);
        $this->assertSame([27000.0, 127000.0, 42333.33], [$q['interest'], $q['total'], $q['instalment']]);
    }

    public function test_the_advance_limit_grows_with_months_of_collections_through_scharge(): void
    {
        $this->history(2, 100000);
        $e = \App\Services\RentAdvance::eligibility($this->co);
        $this->assertFalse($e['eligible'], 'two months is not enough');

        DB::table('sharet_payment_requests')->delete();
        $this->history(3, 100000);
        $this->assertSame([true, 30, 30000.0], array_values(array_intersect_key(\App\Services\RentAdvance::eligibility($this->co), array_flip(['eligible', 'share', 'limit']))));

        DB::table('sharet_payment_requests')->delete();
        $this->history(5, 100000);
        $this->assertSame(60000.0, \App\Services\RentAdvance::eligibility($this->co)['limit']);
    }

    public function test_the_landlord_asks_for_an_advance_and_staff_decide(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $this->fresh();
        $this->history(3, 100000);
        $this->actingAs($this->user($this->co, 'caretaker'))->post('/billing/advance', ['amount' => 20000])->assertForbidden();
        $this->actingAs($this->user($this->co, 'admin'))->post('/billing/advance', ['amount' => 50000])->assertStatus(422);   // over the 30,000 limit
        $this->actingAs($this->user($this->co, 'admin'))->from('/billing')->post('/billing/advance', ['amount' => 20000])->assertRedirect('/billing');
        $a = DB::table('rent_advances')->first();
        $this->assertSame(['requested', 25400.0, 8466.67], [$a->status, (float) $a->total, (float) $a->instalment]);
        $this->assertFalse(\App\Services\RentAdvance::eligibility($this->co)['eligible'], 'one at a time');

        \App\Services\RentAdvance::decide($a->id, 'approved', null);
        \App\Services\RentAdvance::decide($a->id, 'disbursed', null, null, 'SH-PAY-1');
        $this->assertSame(['disbursed', 'SH-PAY-1'], [DB::table('rent_advances')->value('status'), DB::table('rent_advances')->value('disbursed_ref')]);
        $this->assertSame(0.0, \App\Services\RentAdvance::dueNow($this->co), 'the first instalment is a month after payout');
    }

    public function test_the_monthly_instalment_comes_off_the_settlement(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $id = $this->disbursedAdvance(30000, 1);   // 38,100 total, 12,700 a month, one instalment due
        $this->collected(50000);
        $this->payoutTo();
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // 50,000 - 1,250 fee - 12,700 instalment = 36,050
        $this->assertSame('36050.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame(12700.0, (float) DB::table('rent_advances')->where('id', $id)->value('repaid'));
        $this->assertNotNull(DB::table('rent_advance_repayments')->value('sweep_id'));
    }

    public function test_a_failed_payout_puts_the_instalment_back(): void
    {
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $id = $this->disbursedAdvance(30000, 1);
        $this->collected(50000);
        $this->payoutTo();
        $this->failPayouts = true;
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame(0.0, (float) DB::table('rent_advances')->where('id', $id)->value('repaid'));
        $this->assertSame(0, DB::table('rent_advance_repayments')->count());
        $this->assertSame(12700.0, \App\Services\RentAdvance::dueNow($this->co));
    }

    private function moneyForm(array $over = []): array
    {
        return array_merge(['credit_enabled' => 1, 'rate_monthly' => 9, 'terms' => [3, 4, 5], 'term_months' => 3, 'limits' => [3 => 30, 4 => 45, 5 => 60], 'minimum' => 5000,
            'sweep_every_hours' => 2, 'hours' => [1 => ['from' => 8, 'to' => 16], 2 => ['from' => 8, 'to' => 16], 3 => ['from' => 8, 'to' => 16], 4 => ['from' => 8, 'to' => 16], 5 => ['from' => 8, 'to' => 16], 6 => ['from' => 8, 'to' => 12]],
            'charges_enabled' => 1, 'markup_percent' => 50, 'sharet_business_share' => 50, 'deduct_subscription' => 1, 'notify' => 1], $over);
    }

    public function test_staff_change_money_settings_on_screen_without_a_release(): void
    {
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $this->actingAs($this->user($this->co, 'admin'))->post('/system/money', $this->moneyForm())->assertForbidden();
        $staff = $this->user(null, 'sysadmin');
        $this->actingAs($staff)->get('/system/money')->assertOk()->assertSee('Money settings')->assertSee('Rent advances');
        $this->actingAs($staff)->post('/system/money', $this->moneyForm(['rate_monthly' => 8, 'terms' => [3, 6], 'sweep_every_hours' => 1, 'markup_percent' => 40,
            'hours' => [1 => ['from' => 9, 'to' => 17], 7 => ['from' => 10, 'to' => 12]]]))->assertRedirect();

        \Illuminate\Support\Facades\Cache::flush();
        config(['credit.rate_monthly' => 9, 'credit.terms' => [3]]);
        \App\Services\PlatformSettings::apply();   // what every request does at boot
        $this->assertEquals([8.0, [3, 6], 40.0, 0.5], [config('credit.rate_monthly'), config('credit.terms'), config('settlement.charges.markup_percent'), config('settlement.charges.sharet_business_share')]);
        $this->assertSame([1 => [9, 17], 7 => [10, 12]], config('settlement.hours'));
        $this->assertTrue(\App\Services\Settlement::isSlot(\Illuminate\Support\Carbon::parse('2026-11-30 13:00', 'Africa/Nairobi')), 'Monday 13:00, hourly');
        $this->assertFalse(\App\Services\Settlement::isSlot(\Illuminate\Support\Carbon::parse('2026-12-01 10:00', 'Africa/Nairobi')), 'Tuesday has no hours now');
        $this->assertTrue(\App\Services\Settlement::isSlot(\Illuminate\Support\Carbon::parse('2026-11-29 11:00', 'Africa/Nairobi')), 'Sunday 10-12');
    }

    public function test_settlement_slots_follow_the_hours(): void
    {
        $at = fn ($s) => \App\Services\Settlement::isSlot(\Illuminate\Support\Carbon::parse($s, 'Africa/Nairobi'));
        $this->assertSame([true, false, true, false, true, false, false], [$at('2026-12-01 08:00'), $at('2026-12-01 09:00'), $at('2026-12-01 16:00'), $at('2026-12-01 18:00'),
            $at('2026-11-28 12:00'), $at('2026-11-28 14:00'), $at('2026-11-29 10:00')]);
    }

    public function test_the_landlord_chooses_how_many_months_to_repay(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $this->history(3, 100000);
        $admin = $this->user($this->co, 'admin');
        $this->actingAs($admin)->get('/billing')->assertSee('5 months');
        $this->actingAs($admin)->post('/billing/advance', ['amount' => 20000, 'term' => 7])->assertStatus(422);
        $this->actingAs($admin)->post('/billing/advance', ['amount' => 20000, 'term' => 5])->assertRedirect();
        $a = DB::table('rent_advances')->first();
        $this->assertSame([5, 29000.0, 5800.0], [(int) $a->term_months, (float) $a->total, (float) $a->instalment]);
    }

    public function test_staff_tell_an_own_paybill_client_then_move_them_onto_our_rails(): void
    {
        Mail::fake();
        CompanyIntegration::create(['company_id' => $this->co, 'provider' => 'mpesa_daraja', 'enabled' => true, 'credentials' => ['consumer_key' => 'k', 'consumer_secret' => 's', 'passkey' => 'p', 'shortcode' => '600100']]);
        Integrations::forget($this->co, 'mpesa_daraja');
        $this->user($this->co, 'admin');
        $staff = $this->user(null, 'sysadmin');
        $this->assertTrue(\App\Services\Settlement::collectsOwn($this->co));
        $this->actingAs($staff)->get('/system/money')->assertSee('Paybill 600100')->assertSee('Not told yet');

        $this->actingAs($staff)->post("/system/money/{$this->co}/move")->assertStatus(422);   // not told yet
        $this->actingAs($staff)->post("/system/money/{$this->co}/notice", ['subject' => 'Settled every 2 hours', 'body' => 'Hello Danaff'])->assertRedirect();
        Mail::assertSentCount(0);   // Mail::raw is not a mailable; check the record instead
        $this->assertNotNull(\App\Services\Settlement::state($this->co)->get('notice_at'));
        $this->actingAs($staff)->post("/system/money/{$this->co}/move")->assertStatus(422);   // nowhere to settle yet
        $this->payoutTo();
        $this->actingAs($staff)->post("/system/money/{$this->co}/move")->assertRedirect();
        $this->assertFalse(\App\Services\Settlement::collectsOwn($this->co), 'now on scharge rails');
        $this->actingAs($staff)->post("/system/money/{$this->co}/move", ['to' => 'own'])->assertRedirect();
        $this->assertTrue(\App\Services\Settlement::collectsOwn($this->co));
    }

    public function test_money_page_flags_collections_with_no_payout_destination(): void
    {
        $this->collected(8000);
        $this->actingAs($this->user(null, 'sysadmin'))->get('/system/money')->assertSee('no payout destination')->assertSee('KES 8,000 waiting', false);
    }

    public function test_a_client_on_cash_is_skipped_by_settlements_until_moved_back(): void
    {
        $this->collected(8000);
        $this->payoutTo();
        $staff = $this->user(null, 'sysadmin');
        $this->travel(1)->minutes();
        $this->actingAs($staff)->post("/system/money/{$this->co}/cash", ['reason' => 'until real system payments'])->assertRedirect();
        $this->assertTrue(\App\Services\Settlement::onCash($this->co));
        $this->assertSame('On cash', app(SharetPayouts::class)->sweep('2026-11-20T10')[0]['message']);
        $this->actingAs($staff)->get('/system/money')->assertSee('on cash since')->assertSee('No payments through scharge since');
        $this->travel(1)->minutes();
        $this->collected(5000);
        $this->actingAs($staff)->get('/system/money')->assertSee('ready to move back');
        $this->actingAs($staff)->post("/system/money/{$this->co}/cash", ['to' => 'system'])->assertRedirect();
        $this->assertFalse(\App\Services\Settlement::onCash($this->co));
    }

    public function test_a_client_we_collect_for_pays_a_processing_fee_instead_of_a_per_unit_bill(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        config(['settlement.processing.enabled' => true, 'settlement.processing.percent' => 0.75, 'settlement.charges.enabled' => true]);
        $this->assertFalse(\App\Services\Settlement::collectionPricing($this->co), 'no payout destination yet');
        $this->payoutTo();
        $this->assertTrue(\App\Services\Settlement::collectionPricing($this->co));
        $this->assertFalse(\App\Support\FirstBill::eligible(DB::table('companies')->where('id', $this->co)->first()), 'no per-unit first bill');
        \App\Support\Modules::flush();
        $this->assertTrue(\App\Support\Modules::on($this->co, 'expenses'), 'expense management and payroll included');

        $this->collected(10000);
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // Rent collection: 0.75% processing fee plus the transaction charge. 10,000 - 75 = 9,925; Sharet's cost to send it
        // is 95, charged at +50% = 143 (ceil): 9,782 settled
        $this->assertSame('9782.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame(218.0, (float) DB::table('sharet_sweeps')->value('fee'));

        \App\Services\Settlement::mark($this->co, ['cash_at' => now()->toIso8601String()], null);
        $this->assertFalse(\App\Services\Settlement::collectionPricing($this->co), 'on cash: back to the per-unit subscription');
    }

    public function test_a_subscription_client_on_our_rails_pays_the_unit_fee_once_a_month_for_each_house_that_paid(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => false]);
        if (! Schema::hasColumn('companies', 'price_per_unit')) {
            Schema::table('companies', fn (Blueprint $t) => $t->decimal('price_per_unit', 10, 2)->nullable());
        }
        DB::table('companies')->where('id', $this->co)->update(['price_per_unit' => 80]);
        $this->payoutTo();
        $staff = $this->user(null, 'sysadmin');
        $this->actingAs($staff)->post("/system/money/{$this->co}/pricing", ['pricing' => 'subscription'])->assertRedirect();
        $this->assertSame('subscription', \App\Services\Settlement::pricing($this->co));
        $this->assertFalse(\App\Support\FirstBill::eligible(DB::table('companies')->where('id', $this->co)->first()), 'no per-unit bill either');

        $tenant = DB::table('tenancies')->where('company_id', $this->co)->value('tenant_id');
        $pay = fn ($amt) => DB::table('sharet_payment_requests')->insert(['sharet_id' => uniqid('pr_'), 'company_id' => $this->co, 'tenant_id' => $tenant, 'environment' => 'test', 'mode' => 'rail',
            'amount' => $amt, 'status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $pay(10000);
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // 10,000 - 250 flat fee (charges off in this test) - 80 unit fee = 9,670
        $this->assertSame('9670.00', collect($this->sharetCalls)->last()->data()['amount']);
        $pay(5000);   // the same house pays water: no second unit fee this month
        app(SharetPayouts::class)->sweep('2026-11-20T12');
        $this->assertSame('4875.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame(1, DB::table('unit_fee_charges')->count());
        $this->actingAs($staff)->get('/system/money')->assertSee('KES 80 per paid unit a month');
    }

    /** A paid bill for the company's first tenancy: rent + garbage lines, paid through scharge's rails. */
    private function paidBill(float $rent, float $garbage, ?int $tenancyId = null): void
    {
        $tenancy = $tenancyId ?? DB::table('tenancies')->where('company_id', $this->co)->value('id');
        $inv = DB::table('invoices')->insertGetId(['tenancy_id' => $tenancy, 'invoice_type' => 'monthly', 'billing_month' => now()->startOfMonth()->toDateString(),
            'total_amount' => $rent + $garbage, 'total_paid' => $rent + $garbage, 'status' => 'paid', 'company_id' => $this->co]);
        DB::table('invoice_items')->insert(['invoice_id' => $inv, 'item_type' => 'rent', 'description' => 'Rent', 'amount' => $rent]);
        DB::table('invoice_items')->insert(['invoice_id' => $inv, 'item_type' => 'other', 'description' => 'Garbage collection', 'amount' => $garbage]);
        DB::table('sharet_payment_requests')->insert(['sharet_id' => uniqid('pr_bill_'), 'company_id' => $this->co, 'invoice_id' => $inv, 'environment' => 'test', 'mode' => 'rail',
            'amount' => $rent + $garbage, 'status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function garbageAccount(): int
    {
        $acc = DB::table('payout_accounts')->insertGetId(['company_id' => $this->co, 'label' => 'Garbage account', 'type' => 'paybill', 'paybill' => '522522', 'account' => 'GARB1']);
        DB::table('payout_routes')->insert(['company_id' => $this->co, 'property_id' => null, 'charge' => 'garbage', 'payout_account_id' => $acc]);
        \App\Services\SettlementRoutes::flush();

        return $acc;
    }

    public function test_each_charge_is_settled_to_its_own_account_with_its_own_transaction_charge(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => true, 'settlement.processing.add_transaction_charge' => true]);
        $this->payoutTo();   // main account: M-Pesa
        $this->garbageAccount();
        $this->paidBill(10000, 1000);
        $this->assertTrue(\App\Services\SettlementRoutes::active($this->co), 'routes active');
        $this->assertSame([['property_id' => DB::table('properties')->where('company_id', $this->co)->value('id'), 'charge' => 'rent', 'amount' => 10000.0], ['property_id' => DB::table('properties')->where('company_id', $this->co)->value('id'), 'charge' => 'garbage', 'amount' => 1000.0]],
            \App\Services\SettlementRoutes::allocate(DB::table('sharet_payment_requests')->pluck('id')));

        $r = app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame('paid', $r[0]['status']);
        $payouts = collect($this->sharetCalls)->filter(fn ($c) => str_ends_with($c->url(), '/payments'));
        // Rent 10,000 - 75 (0.75%) = 9,925 - 143 charge = 9,782 to M-Pesa; garbage 1,000 - 7.50 = 992 - 143 = 849 to its Paybill
        $this->assertEqualsCanonicalizing(['9782.00', '849.00'], $payouts->map(fn ($c) => $c->data()['amount'])->values()->all());
        $garb = $payouts->first(fn ($c) => $c->data()['to']['type'] === 'paybill');
        $this->assertSame(['type' => 'paybill', 'paybill' => '522522', 'account' => 'GARB1'], $garb->data()['to']);
        $this->assertSame(2, DB::table('sharet_sweep_lines')->where('status', 'paid')->count());
        $this->assertSame(['garbage' => 1000], json_decode(DB::table('sharet_sweep_lines')->where('label', 'Garbage account')->value('charges'), true));
    }

    public function test_scharge_fees_come_off_the_rent_account_first(): void
    {
        Mail::fake();
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => false]);
        $this->payoutTo();
        $this->garbageAccount();
        $this->paidBill(10000, 1000);   // the 6,760 bill is still unpaid
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame('paid', DB::table('subscription_invoices')->where('id', $this->invoice)->value('status'));
        $lines = DB::table('sharet_sweep_lines')->get()->keyBy('label');
        // rent: 10,000 - 250 flat (charges off) - 75 processing = 9,675 available; the 6,760 bill comes off here: 2,915
        $this->assertSame([6760.0, 2915.0], [(float) $lines['Main account']->deducted, (float) $lines['Main account']->net]);
        $this->assertSame(0.0, (float) $lines['Garbage account']->deducted, 'garbage paid out whole (less its own fees)');
    }

    public function test_a_failed_account_payout_is_paid_again_next_slot(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => false]);
        $this->payoutTo();
        $this->garbageAccount();
        $this->paidBill(10000, 1000);
        $this->failPayouts = true;
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame('partial', DB::table('sharet_sweeps')->value('status'));
        $this->assertSame(2, DB::table('sharet_sweep_lines')->where('status', 'failed')->count());
        $this->assertNotNull(DB::table('sharet_payment_requests')->value('sweep_id'), 'the collections stay with the settlement');

        $this->failPayouts = false;
        app(SharetPayouts::class)->sweep('2026-11-20T12');
        $this->assertSame(['paid', 0], [DB::table('sharet_sweeps')->value('status'), DB::table('sharet_sweep_lines')->where('status', '!=', 'paid')->count()]);
    }

    public function test_each_property_can_pay_its_own_way(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        if (! Schema::hasColumn('companies', 'price_per_unit')) {
            Schema::table('companies', fn (Blueprint $t) => $t->decimal('price_per_unit', 10, 2)->nullable());
        }
        DB::table('companies')->where('id', $this->co)->update(['price_per_unit' => 80]);
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => false]);
        $this->payoutTo();
        $other = $this->company('Danaff Two', [['rent_amount' => 20000]], automation: false);
        $tenancy2 = $other['tenancies'][0];
        DB::table('tenancies')->where('id', $tenancy2)->update(['company_id' => $this->co]);
        $prop2 = DB::table('units')->where('id', DB::table('tenancies')->where('id', $tenancy2)->value('unit_id'))->value('property_id');
        DB::table('properties')->where('id', $prop2)->update(['company_id' => $this->co]);
        DB::table('property_settlement')->insert(['company_id' => $this->co, 'property_id' => $prop2, 'pricing' => 'subscription']);
        \App\Services\SettlementRoutes::flush();

        $this->paidBill(10000, 0);              // property 1: rent collection, 0.75%
        $this->paidBill(20000, 0, $tenancy2);   // property 2: per unit, KES 80 for the house that paid
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        // 30,000 - 750 flat (charges off) - 75 (0.75% of property 1) - 80 (unit fee, property 2) = 29,095
        $this->assertSame('29095.00', collect($this->sharetCalls)->last()->data()['amount']);
        $this->assertSame(1, DB::table('unit_fee_charges')->count());
    }

    public function test_the_client_sets_accounts_and_properties_and_staff_can_too(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        $this->fresh();
        $admin = $this->user($this->co, 'admin');
        $this->actingAs($this->user($this->co, 'caretaker'))->get('/billing/settlement')->assertForbidden();
        $this->actingAs($admin)->get('/billing/settlement')->assertOk()->assertSee('Your settlement accounts');
        $this->actingAs($admin)->post('/billing/settlement/accounts', ['label' => 'Garbage account', 'type' => 'paybill', 'paybill' => '522522'])->assertSessionHasErrors('account');
        $this->actingAs($admin)->post('/billing/settlement/accounts', ['label' => 'Garbage account', 'type' => 'paybill', 'paybill' => '522522', 'account' => 'GARB1'])->assertRedirect();
        $acc = DB::table('payout_accounts')->value('id');
        $prop = DB::table('properties')->where('company_id', $this->co)->value('id');
        $this->actingAs($admin)->post('/billing/settlement/routes', ['routes' => ['all' => ['garbage' => $acc], $prop => ['water' => $acc]], 'pricing' => [$prop => 'subscription']])->assertRedirect();
        $this->assertSame(2, DB::table('payout_routes')->where('company_id', $this->co)->count());
        $this->assertSame('subscription', DB::table('property_settlement')->where('property_id', $prop)->value('pricing'));
        $this->assertSame($acc, \App\Services\SettlementRoutes::accountFor($this->co, $prop, 'water'));

        $otherCo = $this->company('Someone Else', [['rent_amount' => 1]], automation: false)['company'];
        $this->actingAs($this->user($otherCo, 'admin'))->post("/billing/settlement/accounts/{$acc}/delete")->assertNotFound();
        $this->actingAs($this->user(null, 'sysadmin'))->get("/billing/settlement?company={$this->co}")->assertOk()->assertSee('Garbage account');
    }

    public function test_a_tenant_ticks_what_they_pay_and_it_goes_exactly_there(): void
    {
        Mail::fake();
        DB::table('subscription_invoices')->update(['status' => 'paid', 'paid_at' => now()]);
        config(['settlement.processing.enabled' => true, 'settlement.charges.enabled' => false]);
        $this->payoutTo();
        $this->garbageAccount();
        $tenancy = DB::table('tenancies')->where('company_id', $this->co)->value('id');
        $inv = DB::table('invoices')->insertGetId(['tenancy_id' => $tenancy, 'invoice_type' => 'monthly', 'billing_month' => now()->startOfMonth()->toDateString(),
            'total_amount' => 11000, 'total_paid' => 0, 'status' => 'sent', 'company_id' => $this->co]);
        $rent = DB::table('invoice_items')->insertGetId(['invoice_id' => $inv, 'item_type' => 'rent', 'description' => 'Rent', 'amount' => 10000]);
        $garb = DB::table('invoice_items')->insertGetId(['invoice_id' => $inv, 'item_type' => 'other', 'description' => 'Garbage collection', 'amount' => 1000]);

        $invoice = \App\Modules\Payments\Models\Invoice::withoutGlobalScopes()->find($inv);
        $this->assertSame([(string) $garb => 1000.0], \App\Services\Sharet\SharetCollections::linesFor($invoice, 1000, [$garb]));
        $this->assertSame([(string) $rent => 10000.0, (string) $garb => 500.0], \App\Services\Sharet\SharetCollections::linesFor($invoice, 10500, [$garb, $rent]), 'fills ticked lines in bill order');

        // The tenant ticked only garbage and paid 1,000: all of it is garbage, none of it rent.
        DB::table('sharet_payment_requests')->insert(['sharet_id' => 'pr_ticked', 'company_id' => $this->co, 'invoice_id' => $inv, 'environment' => 'test', 'mode' => 'rail',
            'amount' => 1000, 'lines' => json_encode([(string) $garb => 1000]), 'status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $parts = \App\Services\SettlementRoutes::allocate(DB::table('sharet_payment_requests')->pluck('id'));
        $this->assertSame([['garbage', 1000.0]], array_map(fn ($p) => [$p['charge'], $p['amount']], $parts));
        app(SharetPayouts::class)->sweep('2026-11-20T10');
        $this->assertSame(['Garbage account'], DB::table('sharet_sweep_lines')->pluck('label')->all(), 'only the garbage account is paid');
    }

    public function test_the_pay_page_lets_the_tenant_tick_each_charge(): void
    {
        $tenancy = DB::table('tenancies')->where('company_id', $this->co)->value('id');
        $inv = DB::table('invoices')->insertGetId(['tenancy_id' => $tenancy, 'invoice_type' => 'monthly', 'billing_month' => now()->startOfMonth()->toDateString(),
            'total_amount' => 11000, 'total_paid' => 0, 'status' => 'sent', 'company_id' => $this->co]);
        DB::table('invoice_items')->insert(['invoice_id' => $inv, 'item_type' => 'rent', 'description' => 'Rent', 'amount' => 10000]);
        DB::table('invoice_items')->insert(['invoice_id' => $inv, 'item_type' => 'other', 'description' => 'Garbage collection', 'amount' => 1000]);
        $this->get('/public/invoice/'.$inv.'?t='.\App\Support\InvoiceLink::token($inv))->assertOk()->assertSee('What are you paying for?')->assertSee('Garbage collection');
    }

    public function test_an_unpaid_company_keeps_only_sms_until_it_pays(): void
    {
        if (! Schema::hasColumn('companies', 'crm_profile')) {
            Schema::table('companies', fn (Blueprint $t) => $t->json('crm_profile')->nullable());
        }
        DB::table('companies')->where('id', $this->co)->update(['crm_profile' => json_encode(['unpaid_suspension' => ['keep' => ['sms'], 'invoice_id' => $this->invoice]])]);
        Route::middleware('web')->get('/sms/probe', fn () => 'sms page');
        $this->fresh();
        $admin = $this->user($this->co, 'admin');
        $this->assertTrue(Modules::on($this->co, 'sms'));
        $this->assertFalse(Modules::on($this->co, 'water'), 'every other service is off while unpaid');
        $this->actingAs($admin)->get('/sms/probe')->assertOk()->assertSee('sms page');
        $this->actingAs($admin)->get('/rent/probe')->assertRedirect('/billing');

        DB::table('subscription_invoices')->where('id', $this->invoice)->update(['status' => 'paid', 'paid_at' => now()]);
        $this->fresh();
        $this->assertTrue(Modules::on($this->co, 'water'), 'paying brings everything back by itself');
        $this->actingAs($admin)->get('/rent/probe')->assertOk();
    }
}
