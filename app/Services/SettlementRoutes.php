<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-property payment models and settlement accounts (owner, 30 Nov 2026; database/schema/2026_11_30_property_settlement.sql).
 *
 *  - A client can hold several payout accounts (payout_accounts): a rent account, a garbage account, a water account...
 *  - Each charge of each property goes to one of them (payout_routes). The most specific route wins: this property and
 *    this charge, this property's default, every property for this charge, every property's default, and finally the
 *    company's single destination (Integrations › Rent collection & payouts), so clients with one account are unchanged.
 *  - Each property pays scharge its own way (property_settlement.pricing): rent collection (processing fee on what is
 *    collected) or per unit per month; empty = the company's choice (Settlement::pricing).
 *
 * A payment is split across a bill's charges by the bill's own matching (invoice_items.payment_id / paid_amount);
 * whatever the lines do not explain is spread over the bill's charges by size.
 */
class SettlementRoutes
{
    public const CHARGES = ['rent' => 'Rent', 'water' => 'Water', 'service_charge' => 'Service charge', 'garbage' => 'Garbage', 'deposit' => 'Deposits', 'other' => 'Other charges'];

    public const TYPES = ['mpesa' => 'M-Pesa number', 'paybill' => 'Paybill', 'till' => 'Till (Buy Goods)', 'bank' => 'Bank account (PesaLink)', 'sharet' => 'Sharet business account'];

    private static array $memo = [];

    public static function installed(): bool
    {
        return self::$memo['installed'] ??= Schema::hasTable('payout_accounts') && Schema::hasTable('payout_routes')
            && Schema::hasTable('property_settlement') && Schema::hasTable('sharet_sweep_lines');
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    /** Does this company send some of its money to accounts of its own choosing (split settlement)? */
    public static function active(int $companyId): bool
    {
        return self::installed() && DB::table('payout_routes')->where('company_id', $companyId)->exists();
    }

    /** The charge a bill line belongs to. Garbage and service charge usually sit under "other" with a description. */
    public static function chargeOf(?string $itemType, ?string $description = null): string
    {
        $t = strtolower((string) $itemType);
        if (isset(self::CHARGES[$t]) && $t !== 'other') {
            return $t;
        }
        $d = strtolower((string) $description);

        return match (true) {
            str_contains($d, 'garbage') || str_contains($d, 'refuse') || str_contains($d, 'waste') || str_contains($d, 'taka') => 'garbage',
            str_contains($d, 'service') => 'service_charge',
            str_contains($d, 'water') => 'water',
            str_contains($d, 'deposit') => 'deposit',
            str_contains($d, 'rent') => 'rent',
            default => 'other',
        };
    }

    /** Sharet `to` for a payout account, or null when incomplete. */
    public static function destination(object $a): ?array
    {
        $to = match ($a->type) {
            'mpesa' => ['type' => 'mpesa', 'phone' => $a->phone],
            'paybill' => ['type' => 'paybill', 'paybill' => $a->paybill, 'account' => $a->account],
            'till' => ['type' => 'till', 'till' => $a->till],
            'bank' => ['type' => 'bank', 'bank' => $a->bank, 'account' => $a->bank_account],
            'sharet' => ['type' => 'sharet', 'sharet_id' => $a->sharet_account],
            default => null,
        };

        return $to && ! in_array(null, $to, true) && ! in_array('', $to, true) ? $to : null;
    }

    /** The payout account (id) for this charge of this property, or null = the company's single destination. */
    public static function accountFor(int $companyId, ?int $propertyId, string $charge): ?int
    {
        if (! self::installed()) {
            return null;
        }
        $routes = self::$memo['routes'][$companyId] ??= DB::table('payout_routes as r')->join('payout_accounts as a', 'a.id', '=', 'r.payout_account_id')
            ->where('r.company_id', $companyId)->where('a.is_active', true)->get(['r.property_id', 'r.charge', 'r.payout_account_id'])
            ->mapWithKeys(fn ($r) => [($r->property_id ?? '*').'|'.$r->charge => (int) $r->payout_account_id])->all();
        foreach ([($propertyId ?? '*').'|'.$charge, ($propertyId ?? '*').'|default', '*|'.$charge, '*|default'] as $k) {
            if (isset($routes[$k])) {
                return $routes[$k];
            }
        }

        return null;
    }

    /** How this property pays scharge: 'collection', 'subscription', or null when the company is not on our rails. */
    public static function propertyPricing(int $companyId, ?int $propertyId): ?string
    {
        $company = Settlement::pricing($companyId);
        if ($company === null || ! $propertyId || ! self::installed()) {
            return $company;
        }
        $own = self::$memo['pricing'][$propertyId] ??= (string) DB::table('property_settlement')->where('property_id', $propertyId)->value('pricing');

        return in_array($own, ['collection', 'subscription'], true) ? $own : $company;
    }

    /**
     * Split these paid collections (sharet_payment_requests ids) into [property_id, charge, amount] parts.
     *
     * @return array<int, array{property_id: ?int, charge: string, amount: float}>
     */
    public static function allocate(iterable $requestIds): array
    {
        $parts = [];
        $add = function (?int $property, string $charge, float $amount) use (&$parts) {
            if ($amount <= 0) {
                return;
            }
            $k = ($property ?? 0).'|'.$charge;
            $parts[$k] ??= ['property_id' => $property, 'charge' => $charge, 'amount' => 0.0];
            $parts[$k]['amount'] = round($parts[$k]['amount'] + $amount, 2);
        };
        $hasItems = Schema::hasTable('invoice_items');
        $invCols = Schema::hasColumn('invoices', 'property_id') ? ['id', 'property_id', 'tenancy_id'] : ['id', 'tenancy_id'];
        foreach (DB::table('sharet_payment_requests')->whereIn('id', collect($requestIds)->all())->get() as $r) {
            $amount = (float) $r->amount;
            $inv = $r->invoice_id ? DB::table('invoices')->where('id', $r->invoice_id)->first($invCols) : null;
            $property = ($inv->property_id ?? null) ? (int) $inv->property_id : self::propertyOfTenant($r->tenant_id, $inv?->tenancy_id);
            $items = $inv && $hasItems ? DB::table('invoice_items')->where('invoice_id', $inv->id)->get(['id', 'item_type', 'description', 'amount', 'paid_amount', 'payment_id']) : collect();
            if ($items->isEmpty()) {
                $add($property, 'rent', $amount);

                continue;
            }
            // 1. The lines the tenant ticked when paying, then the bill's own matching (lines this payment paid).
            $left = $amount;
            $ticked = isset($r->lines) && $r->lines ? (array) json_decode((string) $r->lines, true) : [];
            foreach ($ticked as $itemId => $amt) {
                $it = $items->firstWhere('id', (int) $itemId);
                if ($it && $left > 0) {
                    $take = min($left, (float) $amt);
                    $add($property, self::chargeOf($it->item_type, $it->description), $take);
                    $left = round($left - $take, 2);
                }
            }
            if ($ticked) {
                $items = $items->reject(fn ($it) => isset($ticked[(string) $it->id]))->values();
            }
            $settled = $r->settled_payment_id ?? null;
            if ($settled && ! $ticked) {
                foreach ($items->where('payment_id', $settled) as $it) {
                    $take = min($left, (float) ($it->paid_amount ?: $it->amount));
                    $add($property, self::chargeOf($it->item_type, $it->description), $take);
                    $left = round($left - $take, 2);
                }
            }
            // 2. The rest over the bill's charges by size.
            if ($left > 0) {
                $total = (float) $items->sum('amount');
                $pos = $items->filter(fn ($it) => (float) $it->amount > 0)->values();
                if ($total <= 0 || $pos->isEmpty()) {
                    $add($property, 'rent', $left);

                    continue;
                }
                $given = 0.0;
                foreach ($pos as $i => $it) {
                    $share = $i === $pos->count() - 1 ? round($left - $given, 2) : round($left * (float) $it->amount / $total, 2);
                    $add($property, self::chargeOf($it->item_type, $it->description), $share);
                    $given = round($given + $share, 2);
                }
            }
        }

        return array_values($parts);
    }

    private static function propertyOfTenant($tenantId, $tenancyId = null): ?int
    {
        $q = DB::table('tenancies')->join('units', 'units.id', '=', 'tenancies.unit_id');
        $p = $tenancyId ? (clone $q)->where('tenancies.id', $tenancyId)->value('units.property_id') : null;
        $p ??= $tenantId ? (clone $q)->where('tenancies.tenant_id', $tenantId)->orderByDesc('tenancies.id')->value('units.property_id') : null;

        return $p ? (int) $p : null;
    }

    /** The processing fee on these parts: the % of what was collected for properties on rent collection. */
    public static function processingOn(int $companyId, array $parts): float
    {
        $pct = Settlement::processingPercent();

        return round(array_sum(array_map(fn ($p) => self::propertyPricing($companyId, $p['property_id']) === 'collection' ? $p['amount'] * $pct / 100 : 0.0, $parts)), 2);
    }

    /** Does a payout of these parts carry the transaction charge? Per unit always; rent collection unless switched off. */
    public static function chargeOn(int $companyId, array $parts): bool
    {
        if (! Settlement::chargesEnabled()) {
            return false;
        }
        if (config('settlement.processing.add_transaction_charge')) {
            return true;
        }
        foreach ($parts as $p) {
            if (self::propertyPricing($companyId, $p['property_id']) !== 'collection') {
                return true;
            }
        }

        return false;
    }

    // ---- What the client and staff manage -------------------------------------------------------------------------

    /** @return \Illuminate\Support\Collection<int, object> */
    public static function accounts(int $companyId)
    {
        return self::installed() ? DB::table('payout_accounts')->where('company_id', $companyId)->orderBy('label')->get() : collect();
    }

    /** property_id ('' = every property) => charge => account id */
    public static function routes(int $companyId): array
    {
        $out = [];
        if (! self::installed()) {
            return $out;
        }
        foreach (DB::table('payout_routes')->where('company_id', $companyId)->get() as $r) {
            $out[$r->property_id ?? ''][$r->charge] = (int) $r->payout_account_id;
        }

        return $out;
    }

    /** property_id => 'collection' | 'subscription' (only properties with their own choice) */
    public static function pricings(int $companyId): array
    {
        return self::installed() ? DB::table('property_settlement')->where('company_id', $companyId)->whereNotNull('pricing')->pluck('pricing', 'property_id')->all() : [];
    }
}
