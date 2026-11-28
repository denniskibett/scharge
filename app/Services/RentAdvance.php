<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rent advances (config/credit.php, database/schema/2026_11_28_rent_advances.sql). A landlord who lets scharge collect
 * their rent (Sharet Pay rails) can take credit ahead of time from our licensed lending partner. Price: simple interest
 * a month on the principal (9%: 100,000 over 3 months = 127,000), repaid in equal monthly instalments taken from their
 * settlements (SharetPayouts). Limit: a share of average monthly collections by months of history (3 → 30%, 4 → 45%,
 * 5+ → 60%). Requests wait for scharge staff; the partner pays it out and staff mark it disbursed.
 */
class RentAdvance
{
    public static function installed(): bool
    {
        return Schema::hasTable('rent_advances') && Schema::hasTable('rent_advance_repayments');
    }

    /**
     * What this company can take now.
     *
     * @return array{eligible: bool, months: int, average: float, share: int, limit: float, reason: ?string}
     */
    public static function eligibility(int $companyId): array
    {
        $months = self::history($companyId);
        $count = count($months);
        $average = $count ? round(array_sum(array_slice($months, -5)) / min(5, $count), 2) : 0.0;
        $share = 0;
        foreach ((array) config('credit.limits', []) as $need => $pct) {
            if ($count >= (int) $need) {
                $share = (int) $pct;
            }
        }
        $limit = floor($average * $share / 100 / 100) * 100;   // whole hundreds
        $open = self::installed() ? DB::table('rent_advances')->where('company_id', $companyId)->whereIn('status', ['requested', 'approved', 'disbursed'])->exists() : true;
        $reason = match (true) {
            ! config('credit.enabled') || ! self::installed() => 'Rent advances are not available yet.',
            $open => 'You have an advance in progress; you can take another once it is repaid.',
            $share === 0 => 'Collect your rent through scharge for 3 months to qualify.',
            $limit < (float) config('credit.minimum', 5000) => 'Your collections are too small for an advance yet.',
            default => null,
        };

        return ['eligible' => $reason === null, 'months' => $count, 'average' => $average, 'share' => $share, 'limit' => $reason === null ? $limit : 0.0, 'reason' => $reason];
    }

    /** Full months (Nairobi) of collections through scharge's rails => amount, oldest first; the current month is left out. */
    public static function history(int $companyId): array
    {
        if (! Schema::hasTable('sharet_payment_requests')) {
            return [];
        }
        $rows = DB::table('sharet_payment_requests')->where('company_id', $companyId)->where('mode', 'rail')->where('status', 'paid')
            ->whereNotNull('paid_at')->where('paid_at', '<', now('Africa/Nairobi')->startOfMonth()->utc())->get(['amount', 'paid_at']);
        $by = [];
        foreach ($rows as $r) {
            $m = Carbon::parse($r->paid_at)->tz('Africa/Nairobi')->format('Y-m');
            $by[$m] = ($by[$m] ?? 0) + (float) $r->amount;
        }
        ksort($by);

        return $by;
    }

    /** Terms (months) the landlord can choose. */
    public static function terms(): array
    {
        $terms = array_values(array_unique(array_map('intval', (array) config('credit.terms', [config('credit.term_months', 3)]))));
        sort($terms);

        return $terms ?: [(int) config('credit.term_months', 3)];
    }

    /** @return array{amount: float, rate: float, term: int, interest: float, total: float, instalment: float} */
    public static function quote(float $amount, ?int $term = null): array
    {
        $term ??= (int) config('credit.term_months', 3);
        $rate = (float) config('credit.rate_monthly', 9);
        $interest = round($amount * $rate / 100 * $term, 2);
        $total = round($amount + $interest, 2);

        return ['amount' => $amount, 'rate' => $rate, 'term' => $term, 'interest' => $interest, 'total' => $total, 'instalment' => round($total / $term, 2)];
    }

    /** The landlord asks for an advance: saved for staff to decide; scharge's sysadmins are told. */
    public static function request(int $companyId, float $amount, ?int $userId, ?int $term = null): int
    {
        $term ??= (int) config('credit.term_months', 3);
        abort_unless(in_array($term, self::terms(), true), 422, 'Choose '.implode(', ', self::terms()).' months.');
        $e = self::eligibility($companyId);
        abort_unless($e['eligible'], 422, $e['reason'] ?? 'Not eligible.');
        abort_unless($amount >= (float) config('credit.minimum', 5000) && $amount <= $e['limit'], 422, 'Choose an amount between KES '.number_format((float) config('credit.minimum', 5000)).' and KES '.number_format($e['limit']).'.');
        $q = self::quote($amount, $term);
        $id = DB::table('rent_advances')->insertGetId([
            'company_id' => $companyId, 'amount' => $q['amount'], 'rate_monthly' => $q['rate'], 'term_months' => $q['term'], 'interest' => $q['interest'],
            'total' => $q['total'], 'instalment' => $q['instalment'], 'status' => 'requested', 'limit_at_request' => $e['limit'],
            'basis' => json_encode(['months' => $e['months'], 'average' => $e['average'], 'share' => $e['share']]), 'requested_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $name = DB::table('companies')->where('id', $companyId)->value('name');
        $staff = DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'sysadmin')->whereNotNull('users.email')->pluck('users.email')->all();
        if ($staff) {
            try {
                \Illuminate\Support\Facades\Mail::raw("{$name} asked for a rent advance of KES ".number_format($amount)." ({$q['term']} months, KES ".number_format($q['instalment'])." a month, total KES ".number_format($q['total']).").\n"
                    ."Basis: {$e['months']} months of collections, average KES ".number_format($e['average'])." a month, limit KES ".number_format($e['limit']).".\n\n"
                    .rtrim((string) config('app.url'), '/').'/crm/companies/'.$companyId, fn ($m) => $m->to($staff)->subject('Rent advance request: '.$name.', KES '.number_format($amount)));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $id;
    }

    public static function decide(int $advanceId, string $status, ?int $userId, ?string $reason = null, ?string $ref = null): void
    {
        abort_unless(in_array($status, ['approved', 'declined', 'disbursed', 'cancelled'], true), 422);
        $row = DB::table('rent_advances')->where('id', $advanceId)->first();
        abort_unless($row, 404);
        $allowed = ['approved' => ['requested'], 'declined' => ['requested', 'approved'], 'cancelled' => ['requested', 'approved'], 'disbursed' => ['approved']];
        abort_unless(in_array($row->status, $allowed[$status], true), 422, 'This advance is '.$row->status.'.');
        DB::table('rent_advances')->where('id', $advanceId)->update(array_filter([
            'status' => $status, 'decided_by' => $userId, 'decided_at' => now(), 'decline_reason' => $status === 'declined' ? $reason : null,
            'disbursed_at' => $status === 'disbursed' ? now() : null, 'disbursed_ref' => $status === 'disbursed' ? $ref : null, 'updated_at' => now(),
        ], fn ($v) => $v !== null));
    }

    /** What is due now on disbursed advances: instalments whose date has come, less what is repaid. */
    public static function dueNow(int $companyId): float
    {
        if (! self::installed()) {
            return 0.0;
        }
        return round(DB::table('rent_advances')->where('company_id', $companyId)->where('status', 'disbursed')->get()->sum(fn ($a) => self::dueFor($a)), 2);
    }

    /** Take what is due from collections being settled (inside the sweep's transaction). Returns the total taken. */
    public static function deductFromCollections(int $companyId, float $available, ?int $sweepId = null): float
    {
        if (! self::installed() || $available < 1) {
            return 0.0;
        }
        $taken = 0.0;
        foreach (DB::table('rent_advances')->where('company_id', $companyId)->where('status', 'disbursed')->orderBy('disbursed_at')->lockForUpdate()->get() as $a) {
            $owed = self::dueFor($a);
            $take = min(floor($available - $taken), $owed);
            if ($take < 1) {
                continue;
            }
            DB::table('rent_advance_repayments')->insert(['rent_advance_id' => $a->id, 'company_id' => $companyId, 'sweep_id' => $sweepId, 'amount' => $take, 'created_at' => now(), 'updated_at' => now()]);
            $repaid = round((float) $a->repaid + $take, 2);
            DB::table('rent_advances')->where('id', $a->id)->update(['repaid' => $repaid, 'updated_at' => now()]
                + ($repaid >= (float) $a->total - 0.01 ? ['status' => 'repaid', 'repaid_at' => now()] : []));
            $taken += $take;
        }

        return round($taken, 2);
    }

    private static function dueFor(object $a): float
    {
        $since = Carbon::parse($a->disbursed_at);
        $elapsed = 0;
        for ($k = 1; $k <= (int) $a->term_months; $k++) {
            if ($since->copy()->addMonthsNoOverflow($k)->lte(now())) {
                $elapsed = $k;
            }
        }

        return max(0.0, round(min((float) $a->total, $elapsed * (float) $a->instalment) - (float) $a->repaid, 2));
    }

    /** The company's current advance for the Billing page, or null. */
    public static function current(int $companyId): ?object
    {
        return self::installed() ? DB::table('rent_advances')->where('company_id', $companyId)->whereIn('status', ['requested', 'approved', 'disbursed'])->latest('id')->first() : null;
    }
}
