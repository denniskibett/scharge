<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\BillingLock;
use App\Support\Modules;
use App\Support\Packages;
use App\Support\UnitPricing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The client's package builder on Billing: pick modules, see the monthly fee for your units, save (applies from the next bill). */
class PackageController extends Controller
{
    /** Everything the builder needs (also used by BillingController::index). */
    public static function builder(int $companyId): array
    {
        $company = Company::find($companyId);
        $counts = UnitPricing::unitCounts($companyId);
        $catalogue = Modules::CATALOGUE;

        return [
            'packages' => Packages::all(),
            'addons' => Packages::addons(),
            'modules' => collect(Packages::choosable())->mapWithKeys(fn ($m) => [$m => ['label' => $catalogue[$m]['label'], 'blurb' => $catalogue[$m]['blurb']]])->all(),
            'core' => collect($catalogue)->filter(fn ($m) => ! empty($m['core']))->map(fn ($m) => $m['label'])->values()->all(),
            'current' => Packages::forCompany($companyId),
            'recommended' => Packages::recommended($company),
            'price' => $company?->price_per_unit !== null ? (float) $company->price_per_unit : null,
            'priceList' => config('packages.price_list'),
            'inUse' => $counts['in_use'],
            'vacant' => $counts['vacant'],
            'expected' => (int) ($company?->crm_profile['estimated_units'] ?? 0),
            'vacantRate' => 50,
            'allIn' => Packages::allInPlans(),
            'allInText' => config('packages.all_in'),
            // African pricing: bills are in KES; clients outside Kenya also see their own currency.
            'currency' => $cur = \App\Support\Currency::forCompany($companyId),
            'fx' => $cur !== 'KES' ? (float) (\App\Support\FxRates::rate('KES', $cur) ?? 0) : 1.0,
        ];
    }

    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(BillingLock::PAYERS), 403, 'Only your company admin or accountant can change the package.');
        $companyId = Modules::companyOf($user);
        abort_unless($companyId, 403);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['build', 'all_in'])],
            'modules' => ['array'], 'modules.*' => [Rule::in(Packages::choosable())],
            'plan_id' => ['nullable', 'required_if:mode,all_in', 'integer', Rule::in(array_keys(Packages::allInPlans()))],
        ]);
        $company = Company::findOrFail($companyId);
        if ($data['mode'] === 'all_in') {
            $after = Packages::save($company, 'all_in', null, [], (int) $data['plan_id'], $user->id);
        } else {
            $best = Packages::cheapest(array_values(array_unique($data['modules'] ?? [])));
            $after = Packages::save($company, 'build', $best['key'], $best['addons'], null, $user->id);
        }

        return redirect()->route('billing.index')->with('success', 'Sawa! You are now on '.Packages::label($after).'. Your modules are ready to use, and the new fee applies from your next bill.');
    }
}
