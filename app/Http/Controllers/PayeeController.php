<?php

namespace App\Http\Controllers;

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\Payee;
use App\Services\Expenses\BusinessBooks;
use App\Support\DataList;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Payees (App\Services\Expenses\BusinessBooks): unique, shared ones for everyone plus a business's own named payees.
 * A business's suppliers (type 'vendor', shown as "Supplier") and staff are saved here the way Breve saves suppliers:
 * contact person, KRA PIN, default expense category, how to pay them (M-Pesa / Paybill + account / Till / bank), notes
 * and active. Part of expense management and payroll. Columns from database/schema/2026_11_30_suppliers.sql are only
 * written once they exist.
 */
class PayeeController extends Controller
{
    private const RULES = [
        'name' => 'required|string|max:255',
        'type' => 'required|in:staff,vendor,utility',
        'contact_person' => 'nullable|string|max:255',
        'phone' => 'nullable|string|max:20',
        'email' => 'nullable|email|max:255',
        'location' => 'nullable|string|max:255',
        'id_number' => 'nullable|string|max:20',
        'kra_pin' => 'nullable|string|max:50',
        'nssf_number' => 'nullable|string|max:20',
        'sha_number' => 'nullable|string|max:20',
        'payment_method' => 'nullable|in:mpesa,paybill,till,bank,cash',
        'mpesa_number' => 'nullable|required_if:payment_method,mpesa|string|max:20',
        'paybill_number' => 'nullable|required_if:payment_method,paybill|digits_between:5,7',
        'paybill_account' => 'nullable|string|max:60',
        'till_number' => 'nullable|required_if:payment_method,till|digits_between:5,7',
        'bank_name' => 'nullable|required_if:payment_method,bank|string|max:120',
        'bank_branch' => 'nullable|string|max:120',
        'bank_account' => 'nullable|required_if:payment_method,bank|string|max:60',
        'notes' => 'nullable|string|max:2000',
        'is_active' => 'nullable|boolean',
    ];

    private const MESSAGES = [
        'mpesa_number.required_if' => 'Add the M-Pesa number to pay.',
        'paybill_number.required_if' => 'Add the Paybill number.',
        'paybill_number.digits_between' => 'A Paybill number is 5 to 7 digits.',
        'till_number.required_if' => 'Add the Till number.',
        'till_number.digits_between' => 'A Till number is 5 to 7 digits.',
        'bank_name.required_if' => 'Pick the bank.',
        'bank_account.required_if' => 'Add the bank account number.',
    ];

    /** Validate a payee / supplier: the default category must be one of this business's own. */
    private function validated(Request $request): array
    {
        $in = $request->all();
        foreach ($in as $k => $v) {
            if (is_string($v)) {
                $in[$k] = trim($v) === '' ? null : trim($v);
            }
        }
        // M-Pesa with no number given: pay the phone number.
        if (($in['payment_method'] ?? null) === 'mpesa' && empty($in['mpesa_number']) && ! empty($in['phone'])) {
            $in['mpesa_number'] = $in['phone'];
        }
        $request->merge($in);

        $ids = BusinessBooks::companyIds($request->user());
        $rules = self::RULES + ['expense_category_id' => ['nullable', $ids === null
            ? Rule::exists('expense_categories', 'id')
            : Rule::exists('expense_categories', 'id')->where(fn ($q) => $q->whereIn('company_id', $ids ?: [0]))]];
        $data = $request->validate($rules, self::MESSAGES, ['expense_category_id' => 'category']);

        if (! empty($data['kra_pin'])) {
            $data['kra_pin'] = strtoupper(str_replace(' ', '', $data['kra_pin']));
        }
        if ($request->has('is_active') || ! $request->isMethod('PUT')) {
            $data['is_active'] = $request->boolean('is_active', true);
        }

        return $this->fields($data);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->ajax() || $request->wantsJson();
    }

    /** Only the fields the payees table has (supplier columns arrive with database/schema/2026_11_30_suppliers.sql). */
    private function fields(array $data): array
    {
        return array_filter($data, fn ($k) => Payee::hasColumn($k), ARRAY_FILTER_USE_KEY);
    }

    /** Payees are unique: no name this business can already see (shared or its own). */
    private function unique(string $name, ?int $companyId, ?int $exceptId = null): void
    {
        if (BusinessBooks::payeeNameTaken($name, $companyId, $exceptId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => "A payee called \"{$name}\" already exists. Pick it from the list instead."]);
        }
    }

    private function saved(Payee $payee, string $what): string
    {
        return $payee->type_label.' '.$payee->name.' '.$what.'.';
    }

    private function mine(Request $request, Payee $payee): void
    {
        abort_unless(BusinessBooks::owns($request->user(), $payee), 404);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        BusinessBooks::ensureDefaults(BusinessBooks::companyId($user));
        $payees = BusinessBooks::scopePayees(Payee::query(), $user)
            ->withCount(['expenses' => fn ($q) => BusinessBooks::scopeExpenses($q, $user)])
            ->when(Payee::hasColumn('expense_category_id'), fn ($q) => $q->with('category:id,name'))
            ->orderBy('name')->get();
        $categories = BusinessBooks::scope(ExpenseCategory::query(), $user)->orderBy('name')->get(['id', 'name']);
        $banks = DataList::names('banks-kenya');
        $supplierFields = Payee::hasColumn('payment_method');
        $type = in_array($request->query('type'), array_keys(Payee::TYPES), true) ? $request->query('type') : '';

        return view('payees.index', compact('payees', 'categories', 'banks', 'supplierFields', 'type'));
    }

    public function show(Request $request, Payee $payee)
    {
        abort_unless(BusinessBooks::seesPayee($request->user(), $payee), 404);
        $payee->load(['expenses' => fn ($q) => BusinessBooks::scopeExpenses($q, $request->user()), 'expenses.property', 'expenses.category']);
        if (Payee::hasColumn('expense_category_id')) {
            $payee->load('category:id,name');
        }
        $categories = BusinessBooks::scope(ExpenseCategory::query(), $request->user())->orderBy('name')->get(['id', 'name']);
        $banks = DataList::names('banks-kenya');
        $supplierFields = Payee::hasColumn('payment_method');

        return view('payees.show', compact('payee', 'categories', 'banks', 'supplierFields'));
    }

    public function store(Request $request)
    {
        try {
            $data = $this->validated($request);
            $data['company_id'] = BusinessBooks::companyId($request->user());
            $this->unique($data['name'], $data['company_id']);
            $payee = Payee::forceCreate($data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($this->wantsJson($request)) {
                return response()->json(['success' => false, 'errors' => $e->errors()], 422);
            }
            throw $e;
        } catch (\Exception $e) {
            if ($this->wantsJson($request)) {
                return response()->json(['success' => false, 'message' => 'Failed to create payee: '.$e->getMessage()], 500);
            }
            throw $e;
        }

        return $this->wantsJson($request)
            ? response()->json(['success' => true, 'message' => $this->saved($payee, 'added'), 'data' => $payee], 201)
            : redirect()->route('payees.index')->with('success', $this->saved($payee, 'added'));
    }

    public function update(Request $request, Payee $payee)
    {
        $this->mine($request, $payee);
        try {
            $data = $this->validated($request);
            $this->unique($data['name'], $payee->company_id ?? BusinessBooks::companyId($request->user()), $payee->id);
            $payee->update($data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($this->wantsJson($request)) {
                return response()->json(['success' => false, 'errors' => $e->errors()], 422);
            }
            throw $e;
        } catch (\Exception $e) {
            if ($this->wantsJson($request)) {
                return response()->json(['success' => false, 'message' => 'Failed to update payee: '.$e->getMessage()], 500);
            }
            throw $e;
        }

        return $this->wantsJson($request)
            ? response()->json(['success' => true, 'message' => $this->saved($payee, 'updated'), 'data' => $payee])
            : redirect()->route('payees.index')->with('success', $this->saved($payee, 'updated'));
    }

    public function destroy(Request $request, Payee $payee)
    {
        $this->mine($request, $payee);
        if (($n = $payee->expenses()->count()) > 0) {
            return $this->wantsJson($request)
                ? response()->json(['success' => false, 'message' => "Cannot delete this payee because they have {$n} associated expense(s)."], 400)
                : redirect()->back()->with('error', 'Cannot delete this payee because they have associated expenses.');
        }
        $payee->delete();

        return $this->wantsJson($request)
            ? response()->json(['success' => true, 'message' => 'Payee deleted successfully!'])
            : redirect()->route('payees.index')->with('success', 'Payee deleted successfully!');
    }
}
