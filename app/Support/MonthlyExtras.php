<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly extras (owner, 7 Dec 2026), billed on the 1st for the month before, as one scharge bill that comes off the
 * client's settlements when scharge collects for them (BillPayments::deductFromCollections) or is paid on Billing:
 *   - SMS: 5 per unit per month are included (config packages.sms.included_per_unit); each SMS above that costs
 *     packages.sms.extra_price. Counted from sms_logs (meta.company_id), scharge's own CRM texts left out.
 *   - AI assistant: packages.ai_seat.price per user with an AI seat (crm_profile.ai_seats, chosen on Billing).
 * All prices are set on System › Money.
 */
class MonthlyExtras
{
    public static function includedPerUnit(): int
    {
        return max(0, (int) config('packages.sms.included_per_unit', 5));
    }

    public static function smsPrice(): float
    {
        return (float) config('packages.sms.extra_price', 1);
    }

    public static function seatPrice(): float
    {
        return (float) config('packages.ai_seat.price', 2000);
    }

    /** SMS sent for this company in the month (Nairobi), excluding scharge's own CRM texts. */
    public static function smsSent(int $companyId, Carbon $month): int
    {
        if (! Schema::hasTable('sms_logs') || ! Schema::hasColumn('sms_logs', 'meta')) {
            return 0;
        }
        $from = $month->copy()->tz('Africa/Nairobi')->startOfMonth();

        return DB::table('sms_logs')->where('created_at', '>=', $from->copy()->utc())->where('created_at', '<', $from->copy()->addMonth()->utc())
            ->whereIn('status', ['sent', 'delivered', 'queued', 'success'])
            ->where(fn ($q) => $q->where('meta->company_id', $companyId)->orWhere('meta->company_id', (string) $companyId))
            ->where(fn ($q) => $q->whereNull('meta->campaign')->orWhere('meta->campaign', 'not like', 'SCHARGE%'))
            ->count();
    }

    /** User ids with an AI seat that still belong to the company. @return int[] */
    public static function aiSeats(int $companyId): array
    {
        $ids = array_map('intval', (array) (json_decode((string) DB::table('companies')->where('id', $companyId)->value('crm_profile'), true)['ai_seats'] ?? []));

        return $ids ? DB::table('users')->whereIn('id', $ids)->where('company_id', $companyId)->pluck('id')->map(fn ($i) => (int) $i)->all() : [];
    }

    public static function hasSeat($user): bool
    {
        if (! config('packages.ai_seat.enabled', true) || $user->hasAnyRole(['sysadmin', 'account_manager', 'sales'])) {
            return true;
        }
        $companyId = Modules::companyOf($user);

        return $companyId && in_array((int) $user->id, self::aiSeats((int) $companyId), true);
    }

    /** @return array{lines: array<int, array{month: string, units: int, rate: float, amount: float}>, amount: float, sms: int, included: int, seats: int} */
    public static function forMonth(int $companyId, Carbon $month): array
    {
        $units = FirstBill::units($companyId);
        $sent = self::smsSent($companyId, $month);
        $included = $units * self::includedPerUnit();
        $extra = max(0, $sent - $included);
        $seats = count(self::aiSeats($companyId));
        $label = $month->copy()->tz('Africa/Nairobi')->format('F Y');
        $lines = [];
        if ($extra > 0 && self::smsPrice() > 0) {
            $lines[] = ['month' => "SMS above the {$included} included ({$units} units × ".self::includedPerUnit().") in {$label}: {$sent} sent", 'units' => $extra, 'rate' => self::smsPrice(), 'amount' => round($extra * self::smsPrice(), 2)];
        }
        if ($seats > 0 && self::seatPrice() > 0) {
            $lines[] = ['month' => "AI assistant, {$label}: {$seats} user".($seats > 1 ? 's' : ''), 'units' => $seats, 'rate' => self::seatPrice(), 'amount' => round($seats * self::seatPrice(), 2)];
        }

        return ['lines' => $lines, 'amount' => round(array_sum(array_column($lines, 'amount')), 2), 'sms' => $sent, 'included' => $included, 'seats' => $seats];
    }

    /** Raise the extras bill for a company and month (once). Returns the invoice id, or null when there is nothing to bill. */
    public static function issue(int $companyId, Carbon $month, bool $dry = false): ?int
    {
        $x = self::forMonth($companyId, $month);
        if ($x['amount'] <= 0) {
            return null;
        }
        $number = 'INV-EXTRAS-'.$month->copy()->tz('Africa/Nairobi')->format('Ym').'-'.str_pad((string) $companyId, 4, '0', STR_PAD_LEFT);
        if ($dry || DB::table('subscription_invoices')->where('invoice_number', $number)->exists()) {
            return $dry ? 0 : null;
        }
        $subId = DB::table('company_subscriptions')->where('company_id', $companyId)->orderByDesc('id')->value('id');
        if (! $subId) {
            $plan = DB::table('subscription_plans')->orderBy('id')->value('id');
            if (! $plan) {
                Log::warning('Extras bill not issued: no subscription plan exists', ['company_id' => $companyId]);

                return null;
            }
            $subId = DB::table('company_subscriptions')->insertGetId(['company_id' => $companyId, 'plan_id' => $plan, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
        $row = ['company_subscription_id' => $subId, 'invoice_number' => $number, 'amount' => $x['amount'], 'currency' => 'KES', 'status' => 'pending',
            'due_date' => now()->addDays(7)->toDateString(), 'created_at' => now(), 'updated_at' => now()];
        if (Schema::hasColumn('subscription_invoices', 'invoice_json')) {
            $row['invoice_json'] = json_encode(['extras' => true, 'month' => $month->copy()->tz('Africa/Nairobi')->format('Y-m'), 'lines' => $x['lines'],
                'note' => 'SMS above your monthly allowance and AI assistant users. Taken from your settlements when scharge collects your rent.']);
        }

        return DB::table('subscription_invoices')->insertGetId($row);
    }
}
