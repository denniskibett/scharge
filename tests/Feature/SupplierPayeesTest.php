<?php

namespace Tests\Feature;

use App\Http\Controllers\PayeeController;
use App\Models\User;
use App\Modules\Expenses\Models\Payee;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Suppliers (payees of type 'vendor') saved like Breve's: contact, KRA PIN, category, how to pay, notes, active. */
class SupplierPayeesTest extends RentSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['payees', 'expenses', 'expense_categories'] as $t) Schema::dropIfExists($t);
        $this->payeesTable(true);
        Schema::create('expense_categories', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id')->nullable(), $t->string('name'), $t->text('description')->nullable(), $t->timestamps()]);
        Schema::create('expenses', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('company_id')->nullable(), $t->unsignedBigInteger('property_id')->nullable(), $t->unsignedBigInteger('payee_id')->nullable(),
            $t->unsignedBigInteger('expense_category_id')->nullable(), $t->decimal('amount', 14, 2), $t->string('description')->nullable(), $t->date('expense_date'), $t->string('status')->nullable(), $t->timestamps()]);
        DB::table('companies')->insert([['id' => 3, 'name' => 'Estate Co'], ['id' => 4, 'name' => 'Other Co']]);
        DB::table('users')->insert([['id' => 70, 'name' => 'Manager', 'company_id' => 3], ['id' => 71, 'name' => 'Other', 'company_id' => 4]]);
    }

    /** payees as on live today, plus the supplier columns from database/schema/2026_11_30_suppliers.sql when $suppliers. */
    private function payeesTable(bool $suppliers): void
    {
        Schema::dropIfExists('payees');
        Schema::create('payees', function (Blueprint $t) use ($suppliers) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('slug', 64)->nullable();
            $t->string('name');
            $t->string('type');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            if ($suppliers) {
                foreach (['contact_person', 'location', 'id_number', 'kra_pin', 'nssf_number', 'sha_number', 'payment_method', 'mpesa_number', 'paybill_number',
                    'paybill_account', 'till_number', 'bank_name', 'bank_branch', 'bank_account'] as $c) $t->string($c)->nullable();
                $t->unsignedBigInteger('expense_category_id')->nullable();
                $t->text('notes')->nullable();
                $t->boolean('is_active')->default(true);
            }
            $t->timestamps();
        });
        Payee::flushColumns();
    }

    private function as(int $userId, string $method, array $data = []): Request
    {
        $user = User::withoutGlobalScopes()->find($userId);
        Auth::setUser($user);
        \App\Support\CompanyAccess::flush();
        $r = Request::create('/payees', $method, $data);
        $r->headers->set('Accept', 'application/json');
        $r->setUserResolver(fn () => $user);
        app()->instance('request', $r);

        return $r;
    }

    public function test_a_business_saves_a_supplier_with_how_to_pay_them(): void
    {
        $plumbing = DB::table('expense_categories')->insertGetId(['company_id' => 3, 'name' => 'Repairs & maintenance']);
        $c = app(PayeeController::class);

        $res = $c->store($this->as(70, 'POST', [
            'name' => 'Mama Njeri Hardware', 'type' => 'vendor', 'contact_person' => 'Njeri', 'phone' => '0712345678', 'kra_pin' => 'p051 234567x',
            'expense_category_id' => $plumbing, 'payment_method' => 'paybill', 'paybill_number' => '888880', 'paybill_account' => 'EST-3',
            'notes' => 'Pipes and fittings, 30 days credit', 'is_active' => '1',
        ]));
        $this->assertSame(201, $res->getStatusCode());

        $s = Payee::where('name', 'Mama Njeri Hardware')->firstOrFail();
        $this->assertSame(3, (int) $s->company_id);
        $this->assertSame('P051234567X', $s->kra_pin);
        $this->assertSame($plumbing, (int) $s->expense_category_id);
        $this->assertSame('Supplier', $s->type_label);
        $this->assertSame('Paybill 888880 · acc EST-3', $s->pay_to);
        $this->assertTrue($s->isActive());

        // M-Pesa with no number pays the phone; switching it off hides it from the expense picker.
        $c->update($this->as(70, 'PUT', ['name' => 'Mama Njeri Hardware', 'type' => 'vendor', 'phone' => '0712345678', 'payment_method' => 'mpesa', 'is_active' => '0']), $s);
        $s->refresh();
        $this->assertSame('0712345678', $s->mpesa_number);
        $this->assertSame('M-Pesa 0712345678', $s->pay_to);
        $this->assertFalse($s->isActive());
        $this->assertSame(0, Payee::active()->where('id', $s->id)->count());

        // The other business does not see it and cannot change it.
        $index = $c->index($this->as(71, 'GET'));
        $this->assertFalse($index->getData()['payees']->contains('id', $s->id));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $c->update($this->as(71, 'PUT', ['name' => 'Taken', 'type' => 'vendor']), $s);
    }

    public function test_payment_details_and_category_are_checked(): void
    {
        $theirs = DB::table('expense_categories')->insertGetId(['company_id' => 4, 'name' => 'Their category']);
        $c = app(PayeeController::class);

        $res = $c->store($this->as(70, 'POST', ['name' => 'Fundi Ltd', 'type' => 'vendor', 'payment_method' => 'paybill']));
        $this->assertSame(422, $res->getStatusCode());
        $this->assertArrayHasKey('paybill_number', $res->getData(true)['errors']);

        $res = $c->store($this->as(70, 'POST', ['name' => 'Fundi Ltd', 'type' => 'vendor', 'payment_method' => 'bank', 'bank_name' => 'KCB Bank Kenya Limited']));
        $this->assertArrayHasKey('bank_account', $res->getData(true)['errors']);

        $res = $c->store($this->as(70, 'POST', ['name' => 'Fundi Ltd', 'type' => 'vendor', 'expense_category_id' => $theirs]));
        $this->assertArrayHasKey('expense_category_id', $res->getData(true)['errors']);

        $this->assertSame(0, Payee::where('name', 'Fundi Ltd')->count());

        // Staff for payroll: ID, NSSF, SHA and a bank account.
        $res = $c->store($this->as(70, 'POST', ['name' => 'John Otieno', 'type' => 'staff', 'id_number' => '12345678', 'nssf_number' => 'N1', 'sha_number' => 'S1',
            'payment_method' => 'bank', 'bank_name' => 'Equity Bank (Kenya) Limited', 'bank_branch' => 'Kitengela', 'bank_account' => '0123456789']));
        $this->assertSame(201, $res->getStatusCode());
        $this->assertSame('Equity Bank (Kenya) Limited · Kitengela · 0123456789', Payee::where('name', 'John Otieno')->value('id') ? Payee::where('name', 'John Otieno')->first()->pay_to : null);
    }

    public function test_works_before_the_supplier_columns_exist(): void
    {
        $this->payeesTable(false);
        $c = app(PayeeController::class);

        $res = $c->store($this->as(70, 'POST', ['name' => 'Old Style Supplier', 'type' => 'vendor', 'phone' => '0700000000', 'payment_method' => 'till', 'till_number' => '512345', 'notes' => 'x']));
        $this->assertSame(201, $res->getStatusCode());
        $s = Payee::where('name', 'Old Style Supplier')->firstOrFail();
        $this->assertTrue($s->isActive());
        $this->assertNull($s->pay_to);
        $this->assertSame(1, Payee::active()->where('id', $s->id)->count());
        $this->assertFalse($c->index($this->as(70, 'GET'))->getData()['supplierFields']);
    }

    public function test_supplier_pages_render(): void
    {
        $this->bareLayout();
        $id = DB::table('payees')->insertGetId(['company_id' => 3, 'name' => 'Swift Cleaners', 'type' => 'vendor', 'contact_person' => 'Akinyi',
            'payment_method' => 'till', 'till_number' => '512345', 'notes' => 'Every Friday', 'is_active' => true]);
        $c = app(PayeeController::class);

        $html = $c->show($this->as(70, 'GET'), Payee::find($id))->render();
        $this->assertStringContainsString('Swift Cleaners', $html);
        $this->assertStringContainsString('How you pay them', $html);
        $this->assertStringContainsString('512345', $html);
        $this->assertStringContainsString('Every Friday', $html);
        $this->assertStringContainsString('Paybill number', $html);   // the edit form offers every way to pay

        $html = $c->index($this->as(70, 'GET', ['type' => 'vendor']))->render();
        $this->assertStringContainsString('Suppliers &amp; payees', $html);
        $this->assertStringContainsString('Till 512345', $html);       // pay_to in the list data
        $this->assertStringContainsString('Add a supplier or payee', $html);

        // Recording an expense: the supplier is offered under Suppliers with how to pay it.
        $html = view('partials.modal.expenses-create-modal', ['payees' => Payee::all(), 'properties' => [], 'categories' => []])->render();
        $this->assertStringContainsString('<optgroup label="Suppliers">', $html);
        $this->assertStringContainsString('Swift Cleaners (Till 512345)', $html);
    }
}
