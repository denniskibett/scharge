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
        ];
    }

    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(BillingLock::PAYERS), 403, 'Only your company admin or accountant can change the package.');
        $companyId = Modules::companyOf($user);
        abort_unless($companyId, 403);
        $data = $request->validate(['modules' => ['array'], 'modules.*' => [Rule::in(Packages::choosable())]]);
        $best = Packages::cheapest(array_values(array_unique($data['modules'] ?? [])));
        $after = Packages::save(Company::findOrFail($companyId), $best['key'], $best['addons'], $user->id);
        $label = Packages::all()[$after['key']]['label'].($after['addons'] ? ' + '.implode(', ', array_map(fn ($m) => Modules::label($m), $after['addons'])) : '');

        return redirect()->route('billing.index')->with('success', 'Your package is now '.$label.'. The modules are ready to use, and the new fee applies from your next bill.');
    }
}
