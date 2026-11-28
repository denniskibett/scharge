<?php

namespace App\Modules\CRM\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\RentAdvance;
use Illuminate\Http\Request;

/** Staff decide a rent advance: approve, decline, or mark it paid out once the lending partner has sent it. Sysadmin only. */
class CrmAdvanceController extends Controller
{
    public function decide(Request $request, Company $crmCompany, int $advance)
    {
        abort_unless($request->user()->hasRole('sysadmin'), 403, 'Only a sysadmin decides rent advances.');
        abort_unless(\Illuminate\Support\Facades\DB::table('rent_advances')->where('id', $advance)->where('company_id', $crmCompany->id)->exists(), 404);
        $data = $request->validate(['status' => ['required', 'in:approved,declined,disbursed,cancelled'], 'reason' => ['nullable', 'string', 'max:255'], 'ref' => ['nullable', 'string', 'max:120']]);
        RentAdvance::decide($advance, $data['status'], $request->user()->id, $data['reason'] ?? null, $data['ref'] ?? null);
        app(\App\Modules\CRM\Services\ContactService::class)->log($crmCompany, 'note', 'Rent advance '.$data['status'], $data['reason'] ?? $data['ref'] ?? null, [], null, $request->user()->id);

        return back()->with('success', 'Rent advance '.$data['status'].'.');
    }
}
