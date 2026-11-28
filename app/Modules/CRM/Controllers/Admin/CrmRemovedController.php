<?php

namespace App\Modules\CRM\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\CRM\Support\CrmAccess;
use Illuminate\Http\Request;

/** Companies removed from the CRM (soft-deleted): kept on record, restored by hand or when they get in touch again. */
class CrmRemovedController extends Controller
{
    public function index(Request $request)
    {
        $q = Company::withoutGlobalScopes(['customers', 'not_deleted'])->whereNotNull('companies.deleted_at')->with('owner:id,name')->latest('deleted_at');
        if (! $request->user()->hasRole('sysadmin')) {
            $q->where('owner_id', $request->user()->id);
        }

        return view('crm.removed', ['companies' => $q->paginate(50)]);
    }

    public function restore(Request $request, Company $crmCompany)
    {
        CrmAccess::authorizeCompany($crmCompany, $request->user());
        $crmCompany->restoreRemoved('restored by '.$request->user()->name, $request->user()->id);

        return redirect()->route('crm.companies.show', $crmCompany)->with('success', $crmCompany->name.' is back in the CRM with its history.');
    }
}
