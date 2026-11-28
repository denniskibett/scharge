<?php

namespace App\Modules\CRM\Support;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Room to negotiate with serious clients. The published area price stays; once a deal is serious (config
 * packages.negotiation.stages) the account manager can agree a lower price per unit. Up to max_discount % below the
 * list price it is agreed at once; deeper waits for a sysadmin. The agreed price becomes the billing price
 * (companies.price_per_unit) when the deal is marked Won, so nothing is billed before then.
 *
 * State: companies.crm_profile.negotiated = {list, price, discount, band, note, status: agreed|pending|approved|applied,
 * by, at, approved_by?, approved_at?, applied_at?}.
 */
class NegotiatedPrice
{
    public static function maxDiscount(): float
    {
        return (float) config('packages.negotiation.max_discount', 20);
    }

    public static function allowed(Company $company): bool
    {
        return in_array($company->crm_stage, (array) config('packages.negotiation.stages', ['demo_booked', 'proposal', 'negotiation', 'won']), true);
    }

    /** Record the agreed price. Returns the saved state. */
    public static function propose(Company $company, float $list, float $price, string $band, ?string $note, User $by): array
    {
        abort_unless(self::allowed($company), 422, 'Negotiate once the deal is serious: Demo booked, Proposal, Negotiation or Won.');
        abort_unless($list > 0 && $price > 0 && $price <= $list, 422, 'The agreed price must be above zero and not above the list price.');
        $discount = round((1 - $price / $list) * 100, 1);
        $needsApproval = $discount > self::maxDiscount() && ! $by->hasRole('sysadmin');
        $state = ['list' => $list, 'price' => $price, 'discount' => $discount, 'band' => $band, 'note' => $note,
            'status' => $needsApproval ? 'pending' : 'agreed', 'by' => $by->id, 'at' => now()->toDateTimeString()];
        self::store($company, $state);
        app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note',
            'Price '.($needsApproval ? 'proposed (needs approval)' : 'agreed').': KES '.number_format($price).' per unit ('.$discount.'% off KES '.number_format($list).', '.$band.')', $note, [], null, $by->id);
        if ($company->crm_stage === 'won' && ! $needsApproval) {
            self::apply($company->fresh());
        }

        return $state;
    }

    public static function approve(Company $company, User $by): void
    {
        abort_unless($by->hasRole('sysadmin'), 403, 'Only a sysadmin approves a discount above '.self::maxDiscount().'%.');
        $state = (array) ($company->profile('negotiated') ?? []);
        abort_unless(($state['status'] ?? null) === 'pending', 422, 'Nothing waiting for approval.');
        $state['status'] = 'approved';
        $state['approved_by'] = $by->id;
        $state['approved_at'] = now()->toDateTimeString();
        self::store($company, $state);
        app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note', 'Price approved: KES '.number_format($state['price']).' per unit ('.$state['discount'].'% off)', null, [], null, $by->id);
        if ($company->crm_stage === 'won') {
            self::apply($company->fresh());
        }
    }

    /** On Won: the agreed (or approved) price becomes the billing price per unit. */
    public static function apply(Company $company): bool
    {
        $state = (array) ($company->profile('negotiated') ?? []);
        if (! in_array($state['status'] ?? null, ['agreed', 'approved'], true) || empty($state['price'])) {
            return false;
        }
        DB::table('companies')->where('id', $company->id)->update(['price_per_unit' => $state['price']]);
        $state['status'] = 'applied';
        $state['applied_at'] = now()->toDateTimeString();
        self::store($company->fresh(), $state);
        app(\App\Modules\CRM\Services\ContactService::class)->log($company, 'note', 'Agreed price is now their billing price: KES '.number_format($state['price']).' per unit', null, [], null, null);

        return true;
    }

    private static function store(Company $company, array $state): void
    {
        $profile = $company->crm_profile ?? [];
        $profile['negotiated'] = $state;
        $company->forceFill(['crm_profile' => $profile])->saveQuietly();
    }
}
