<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Settlement;
use App\Services\SettlementRoutes;
use App\Support\BillingLock;
use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Billing › Accounts & properties (/billing/settlement): the client's settlement accounts (rent account, garbage
 * account...), which account each charge of each property is settled to, and how each property pays scharge (rent
 * collection or per unit per month). The client's admin or accountant manages it; a sysadmin can do it for any client
 * (?company=ID, also linked from System › Money). When a client changes it, their account manager and sysadmins are told.
 */
class SettlementAccountsController extends Controller
{
    private function company(Request $request): int
    {
        $user = $request->user();
        if ($user->hasRole('sysadmin') && $request->filled('company')) {
            return (int) Company::withoutGlobalScopes()->findOrFail((int) $request->input('company'))->id;
        }
        abort_unless($user->hasAnyRole(BillingLock::PAYERS), 403, 'Only your company admin or accountant can change settlement accounts.');
        $id = Modules::companyOf($user);
        abort_unless($id, 403);

        return (int) $id;
    }

    public function show(Request $request)
    {
        abort_unless(SettlementRoutes::installed(), 404, 'Settlement accounts are not set up yet.');
        $companyId = $this->company($request);
        $company = Company::withoutGlobalScopes()->find($companyId);
        $properties = DB::table('properties')->where('company_id', $companyId)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($p) => (object) ['id' => $p->id, 'name' => $p->name, 'units' => DB::table('units')->where('property_id', $p->id)->count()]);
        $main = \App\Models\CompanyIntegration::where('company_id', $companyId)->where('provider', 'sharet_payouts')->first();

        return view('billing.settlement', [
            'company' => $company, 'properties' => $properties, 'accounts' => SettlementRoutes::accounts($companyId),
            'routes' => SettlementRoutes::routes($companyId), 'pricings' => SettlementRoutes::pricings($companyId),
            'companyPricing' => Settlement::pricing($companyId), 'onCash' => Settlement::onCash($companyId), 'ownPaybill' => Settlement::collectsOwn($companyId),
            'main' => $main ? \App\Services\Sharet\SharetPayouts::destination($main) : null,
            'staff' => $request->user()->hasRole('sysadmin') && $request->filled('company'),
        ]);
    }

    public function saveAccount(Request $request)
    {
        $companyId = $this->company($request);
        $d = $request->validate([
            'id' => ['nullable', 'integer'],
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(array_keys(SettlementRoutes::TYPES))],
            'phone' => ['nullable', 'required_if:type,mpesa', 'regex:/^(\+?254|0)?7\d{8}$|^(\+?254|0)?1\d{8}$/'],
            'paybill' => ['nullable', 'required_if:type,paybill', 'digits_between:5,7'],
            'account' => ['nullable', 'required_if:type,paybill', 'string', 'max:60'],
            'till' => ['nullable', 'required_if:type,till', 'digits_between:5,7'],
            'bank' => ['nullable', 'required_if:type,bank', 'string', 'max:80'],
            'bank_account' => ['nullable', 'required_if:type,bank', 'string', 'max:40'],
            'sharet_account' => ['nullable', 'required_if:type,sharet', 'string', 'max:40'],
        ]);
        $row = ['label' => $d['label'], 'type' => $d['type'], 'is_active' => true, 'updated_at' => now()];
        foreach (['phone', 'paybill', 'account', 'till', 'bank', 'bank_account', 'sharet_account'] as $f) {
            $row[$f] = $d[$f] ?? null;
        }
        if (! empty($d['id'])) {
            abort_unless(DB::table('payout_accounts')->where('id', $d['id'])->where('company_id', $companyId)->exists(), 404);
            DB::table('payout_accounts')->where('id', $d['id'])->update($row);
        } else {
            DB::table('payout_accounts')->insert($row + ['company_id' => $companyId, 'created_by' => $request->user()->id, 'created_at' => now()]);
        }
        $this->tell($request, $companyId, (empty($d['id']) ? 'added' : 'changed').' the settlement account "'.$d['label'].'" ('.SettlementRoutes::TYPES[$d['type']].')');

        return back()->with('success', 'Account saved.');
    }

    public function deleteAccount(Request $request, int $account)
    {
        $companyId = $this->company($request);
        $row = DB::table('payout_accounts')->where('id', $account)->where('company_id', $companyId)->first();
        abort_unless($row, 404);
        DB::transaction(function () use ($account) {
            DB::table('payout_routes')->where('payout_account_id', $account)->delete();
            DB::table('payout_accounts')->where('id', $account)->delete();
        });
        $this->tell($request, $companyId, 'removed the settlement account "'.$row->label.'"; its charges go to the main account');

        return back()->with('success', 'Account removed. Its charges now go to your main account.');
    }

    /** Which account each charge goes to (per property or for all), and each property's payment model. */
    public function saveRoutes(Request $request)
    {
        $companyId = $this->company($request);
        $charges = array_merge(['default'], array_keys(SettlementRoutes::CHARGES));
        $request->validate(['routes' => ['nullable', 'array'], 'pricing' => ['nullable', 'array'], 'pricing.*' => ['nullable', Rule::in(['', 'collection', 'subscription'])]]);
        $accounts = DB::table('payout_accounts')->where('company_id', $companyId)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $properties = DB::table('properties')->where('company_id', $companyId)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $rows = [];
        foreach ((array) $request->input('routes', []) as $prop => $byCharge) {
            $propertyId = $prop === 'all' ? null : (int) $prop;
            if ($propertyId !== null && ! in_array($propertyId, $properties, true)) {
                continue;
            }
            foreach ((array) $byCharge as $charge => $acc) {
                if (in_array($charge, $charges, true) && in_array((int) $acc, $accounts, true)) {
                    $rows[] = ['company_id' => $companyId, 'property_id' => $propertyId, 'charge' => $charge, 'payout_account_id' => (int) $acc, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        DB::transaction(function () use ($companyId, $rows, $request, $properties) {
            DB::table('payout_routes')->where('company_id', $companyId)->delete();
            if ($rows) {
                DB::table('payout_routes')->insert($rows);
            }
            foreach ((array) $request->input('pricing', []) as $prop => $pricing) {
                if (! in_array((int) $prop, $properties, true)) {
                    continue;
                }
                DB::table('property_settlement')->updateOrInsert(['property_id' => (int) $prop],
                    ['company_id' => $companyId, 'pricing' => $pricing ?: null, 'updated_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]);
            }
        });
        SettlementRoutes::flush();
        $this->tell($request, $companyId, 'changed which account each charge is settled to and how each property pays');

        return back()->with('success', 'Saved. The next settlement follows these accounts and payment models.');
    }

    /** A client change is logged on the CRM timeline and their account manager and sysadmins are emailed. */
    private function tell(Request $request, int $companyId, string $what): void
    {
        $user = $request->user();
        if ($user->hasRole('sysadmin')) {
            return;   // staff made it themselves
        }
        $company = Company::withoutGlobalScopes()->find($companyId);
        try {
            app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note', 'Settlement accounts changed by the client', $user->name.' '.$what.'.', [], null, $user->id);
        } catch (\Throwable $e) {
            report($e);
        }
        $to = array_values(array_unique(array_filter(array_merge(
            [$company?->owner_id ? DB::table('users')->where('id', $company->owner_id)->value('email') : null],
            DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', 'sysadmin')->pluck('users.email')->all()
        ), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        if ($to) {
            try {
                \Illuminate\Support\Facades\Mail::raw($company?->name.': '.$user->name.' '.$what.".\n\n".route('billing.settlement', ['company' => $companyId]),
                    fn ($m) => $m->to($to)->subject($company?->name.' changed their settlement accounts'));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
