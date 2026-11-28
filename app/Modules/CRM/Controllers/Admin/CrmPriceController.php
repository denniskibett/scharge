<?php

namespace App\Modules\CRM\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\CRM\Support\CrmAccess;
use App\Modules\CRM\Support\NegotiatedPrice;
use Illuminate\Http\Request;

/** Room to negotiate: the account manager agrees a price per unit with a serious client (NegotiatedPrice). */
class CrmPriceController extends Controller
{
    public function store(Request $request, Company $crmCompany)
    {
        CrmAccess::authorizeCompany($crmCompany, $request->user());
        $bands = (array) config('packages.price_list.bands');
        $types = (array) config('packages.price_list.types');
        $data = $request->validate([
            'type' => ['required', 'integer', 'min:0', 'max:'.(count($types) - 1)],
            'band' => ['required', 'integer', 'min:0', 'max:'.(count($bands) - 1)],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $list = (float) $types[$data['type']]['rates'][$data['band']];
        $state = NegotiatedPrice::propose($crmCompany, $list, (float) $data['price'], $types[$data['type']]['name'].', '.$bands[$data['band']]['name'], $data['note'] ?? null, $request->user());

        return back()->with($state['status'] === 'pending' ? 'warning' : 'success', $state['status'] === 'pending'
            ? 'KES '.number_format($state['price']).' is '.$state['discount'].'% off list: sent to a sysadmin to approve.'
            : 'Agreed: KES '.number_format($state['price']).' per unit. It becomes their billing price when the deal is Won.');
    }

    public function approve(Request $request, Company $crmCompany)
    {
        NegotiatedPrice::approve($crmCompany, $request->user());

        return back()->with('success', 'Discount approved.');
    }
}
