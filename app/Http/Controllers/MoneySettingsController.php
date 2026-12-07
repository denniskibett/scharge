<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Services\Integrations;
use App\Services\PlatformSettings;
use App\Services\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * System › Money (/system/money, sysadmins): rent advance terms, settlement rules, clients with no payout destination,
 * and moving own-Paybill clients onto scharge's rails one by one (write the notice, send it, then move them).
 */
class MoneySettingsController extends Controller
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function index()
    {
        return view('system.money', [
            'days' => self::DAYS,
            'saved' => CompanyIntegration::whereNull('company_id')->where('provider', PlatformSettings::PROVIDER)->first(),
            'ownPaybill' => self::ownPaybill(),
            'noDestination' => self::noDestination(),
            'onCash' => self::onCashList(),
            'railClients' => Company::query()->orderBy('name')->get(['id', 'name'])->filter(fn ($c) => Settlement::onRails((int) $c->id))
                ->map(fn ($c) => ['company' => $c, 'pricing' => Settlement::pricing((int) $c->id), 'chosen' => Settlement::state((int) $c->id)?->get('pricing'), 'rate' => Settlement::unitRate((int) $c->id)])->values(),
            'customers' => Company::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'credit_enabled' => ['nullable', 'boolean'], 'rate_monthly' => ['required', 'numeric', 'min:0', 'max:30'],
            'terms' => ['required', 'array', 'min:1'], 'terms.*' => ['integer', 'between:1,12'], 'term_months' => ['required', 'integer', 'between:1,12'],
            'limits' => ['required', 'array'], 'limits.*' => ['nullable', 'numeric', 'between:0,100'], 'minimum' => ['required', 'numeric', 'min:0'],
            'sweep_every_hours' => ['required', 'integer', 'between:1,12'], 'hours' => ['required', 'array'], 'hours.*.from' => ['nullable', 'integer', 'between:0,23'], 'hours.*.to' => ['nullable', 'integer', 'between:0,23'],
            'rails_for_all' => ['nullable', 'boolean'], 'charges_enabled' => ['nullable', 'boolean'], 'markup_percent' => ['required', 'numeric', 'between:0,500'],
            'sharet_business_share' => ['required', 'numeric', 'between:0,100'], 'processing_enabled' => ['nullable', 'boolean'], 'processing_percent' => ['nullable', 'numeric', 'between:0,10'], 'default_pricing' => ['nullable', 'in:collection,subscription'], 'add_transaction_charge' => ['nullable', 'boolean'], 'sms_included' => ['nullable', 'integer', 'between:0,100'], 'sms_price' => ['nullable', 'numeric', 'between:0,50'], 'ai_seat_price' => ['nullable', 'numeric', 'between:0,100000'], 'deduct_subscription' => ['nullable', 'boolean'], 'notify' => ['nullable', 'boolean'],
        ]);
        $terms = array_values(array_unique(array_map('intval', $d['terms'])));
        sort($terms);
        $limits = [];
        foreach ($d['limits'] as $months => $pct) {
            if ($pct !== null && $pct !== '' && (int) $months > 0) {
                $limits[(int) $months] = (float) $pct;
            }
        }
        ksort($limits);
        $hours = [];
        foreach (self::DAYS as $n => $day) {
            $from = $d['hours'][$n]['from'] ?? null;
            $to = $d['hours'][$n]['to'] ?? null;
            if ($from !== null && $to !== null && (int) $to >= (int) $from) {
                $hours[$n] = [(int) $from, (int) $to];
            }
        }
        PlatformSettings::save([
            'credit.enabled' => $request->boolean('credit_enabled'), 'credit.rate_monthly' => (float) $d['rate_monthly'], 'credit.terms' => $terms,
            'credit.term_months' => in_array((int) $d['term_months'], $terms, true) ? (int) $d['term_months'] : $terms[0],
            'credit.limits' => $limits, 'credit.minimum' => (float) $d['minimum'],
            'settlement.sweep_every_hours' => (int) $d['sweep_every_hours'], 'settlement.hours' => $hours,
            'settlement.rails_for_all' => $request->boolean('rails_for_all'), 'settlement.charges.enabled' => $request->boolean('charges_enabled'),
            'settlement.charges.markup_percent' => (float) $d['markup_percent'], 'settlement.charges.sharet_business_share' => round((float) $d['sharet_business_share'] / 100, 4),
            'settlement.deduct_subscription' => $request->boolean('deduct_subscription'), 'settlement.notify' => $request->boolean('notify'),
            'settlement.processing.enabled' => $request->boolean('processing_enabled'), 'settlement.processing.percent' => (float) ($d['processing_percent'] ?? config('settlement.processing.percent')),
            'settlement.processing.default_pricing' => $d['default_pricing'] ?? config('settlement.processing.default_pricing'),
            'settlement.processing.add_transaction_charge' => $request->boolean('add_transaction_charge'),
            'packages.sms.included_per_unit' => (int) ($d['sms_included'] ?? config('packages.sms.included_per_unit')), 'packages.sms.extra_price' => (float) ($d['sms_price'] ?? config('packages.sms.extra_price')),
            'packages.ai_seat.price' => (float) ($d['ai_seat_price'] ?? config('packages.ai_seat.price')),
        ], $request->user()->id);

        return back()->with('success', 'Money settings saved. They apply from now on.');
    }

    /** Email the notice (text as staff edited it) to the company's admins and accountants, then record it. */
    public function notice(Request $request, int $company)
    {
        $c = Company::withoutGlobalScopes()->findOrFail($company);
        $d = $request->validate(['subject' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:5000']]);
        $to = self::payers($c->id);
        abort_unless($to, 422, $c->name.' has no admin or accountant with an email address.');
        \Illuminate\Support\Facades\Mail::raw($d['body'], fn ($m) => $m->to($to)->subject($d['subject']));
        Settlement::mark($c->id, ['notice_at' => now()->toIso8601String(), 'notice_by' => $request->user()->id, 'notice_to' => $to, 'notice_subject' => $d['subject']], $request->user()->id);

        return back()->with('success', 'Notice sent to '.implode(', ', $to).'.');
    }

    /** Move a told client onto scharge's rails, or back to their own Paybill. */
    public function move(Request $request, int $company)
    {
        $c = Company::withoutGlobalScopes()->findOrFail($company);
        $back = $request->input('to') === 'own';
        if (! $back) {
            abort_unless(Settlement::state($c->id)?->get('notice_at'), 422, 'Send them the notice first.');
            abort_unless(self::destinationSet($c->id), 422, 'Set where '.$c->name.' is settled to first (Integrations › Sharet payouts).');
        }
        Settlement::mark($c->id, ['moved_at' => $back ? null : now()->toIso8601String(), 'moved_by' => $request->user()->id], $request->user()->id);

        return back()->with('success', $back ? $c->name.' collects on its own Paybill again.' : $c->name.' now collects on scharge\'s rails and is settled every slot.');
    }

    /** Choose how a client on our rails pays: collection (processing fee), subscription (per paid unit), or the default. */
    public function pricing(Request $request, int $company)
    {
        $c = Company::withoutGlobalScopes()->findOrFail($company);
        $d = $request->validate(['pricing' => ['required', 'in:default,collection,subscription']]);
        Settlement::mark($c->id, ['pricing' => $d['pricing'] === 'default' ? null : $d['pricing']], $request->user()->id);

        return back()->with('success', $c->name.' now pays '.(Settlement::pricing($c->id) === 'subscription' ? 'the per-unit fee for each house that pays, from collections.' : 'the processing fee on what is collected.'));
    }

    /** Put a client on cash (tenants pay rent and water in cash, recorded in scharge; nothing settled) or back on system payments. Their scharge bill is unaffected. */
    public function cash(Request $request, int $company)
    {
        $c = Company::withoutGlobalScopes()->findOrFail($company);
        $back = $request->input('to') === 'system';
        Settlement::mark($c->id, ['cash_at' => $back ? null : now()->toIso8601String(), 'cash_by' => $request->user()->id, 'cash_reason' => $back ? null : $request->input('reason')], $request->user()->id);

        return back()->with('success', $back ? $c->name.' is back on system payments.' : $c->name.' is on cash: its tenants pay rent and water in cash and settlements skip it. Its scharge bill is still due on Billing.');
    }

    /** Clients on cash, with any real payments that have come through scharge since. */
    public static function onCashList(): array
    {
        $out = [];
        foreach (CompanyIntegration::where('provider', 'settlement')->whereNotNull('company_id')->get() as $row) {
            if (! $row->get('cash_at') || ! ($c = Company::withoutGlobalScopes()->find($row->company_id))) {
                continue;
            }
            $since = \Illuminate\Support\Carbon::parse($row->get('cash_at'));
            $paid = \Illuminate\Support\Facades\Schema::hasTable('sharet_payment_requests')
                ? DB::table('sharet_payment_requests')->where('company_id', $c->id)->where('status', 'paid')->where('paid_at', '>=', $since)->selectRaw('count(*) n, coalesce(sum(amount), 0) s')->first() : null;
            $out[] = ['company' => $c, 'since' => $since, 'reason' => $row->get('cash_reason'), 'payments' => (int) ($paid->n ?? 0), 'amount' => (float) ($paid->s ?? 0)];
        }

        return $out;
    }

    /** Clients with their own Daraja (own Paybill) who are not white label: candidates to move onto scharge's rails. */
    public static function ownPaybill(): array
    {
        $out = [];
        $ids = CompanyIntegration::where('provider', 'mpesa_daraja')->whereNotNull('company_id')->where('enabled', true)->pluck('company_id')->unique();
        foreach ($ids as $id) {
            if (! Integrations::daraja((int) $id) || Settlement::ownRails((int) $id)) {
                continue;
            }
            $c = Company::withoutGlobalScopes()->find($id);
            if (! $c) {
                continue;
            }
            $state = Settlement::state((int) $id);
            $out[] = ['company' => $c, 'state' => $state, 'payers' => self::payers((int) $id), 'destination' => self::destinationSet((int) $id),
                'shortcode' => Integrations::daraja((int) $id)?->get('shortcode'), 'notice' => self::draft($c)];
        }

        return $out;
    }

    /** Companies with rail collections waiting but nowhere to settle them. */
    public static function noDestination(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sharet_payment_requests')) {
            return [];
        }
        $rows = DB::table('sharet_payment_requests')->where('mode', 'rail')->where('status', 'paid')->whereNull('sweep_id')->whereNotNull('company_id')
            ->groupBy('company_id')->selectRaw('company_id, sum(amount) as waiting, count(*) as n')->get();
        $out = [];
        foreach ($rows as $r) {
            if (! self::destinationSet((int) $r->company_id) && ! Settlement::onCash((int) $r->company_id)) {
                $out[] = ['company' => Company::withoutGlobalScopes()->find($r->company_id), 'waiting' => (float) $r->waiting, 'n' => (int) $r->n];
            }
        }

        return array_values(array_filter($out, fn ($x) => $x['company']));
    }

    public static function destinationSet(int $companyId): bool
    {
        return Settlement::destinationSet($companyId);
    }

    public static function payers(int $companyId): array
    {
        return DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('users.company_id', $companyId)->whereIn('roles.name', \App\Support\BillingLock::PAYERS)->whereNotNull('users.email')->pluck('users.email')->unique()->values()->all();
    }

    /** The notice, ready for staff to edit before sending. */
    public static function draft(Company $c): array
    {
        $hours = [];
        foreach (self::DAYS as $n => $day) {
            if ($h = config('settlement.hours.'.$n)) {
                $hours[] = $day.' '.sprintf('%02d:00-%02d:00', $h[0], $h[1]);
            }
        }
        $every = (int) config('settlement.sweep_every_hours', 2);
        $markup = rtrim(rtrim(number_format((float) config('settlement.charges.markup_percent', 50), 1), '0'), '.');
        $body = "Hello {$c->name} team,\n\n"
            ."From next week, your tenants' rent will come through Sharet Pay, scharge's payment rails, instead of straight to your Paybill. "
            ."Nothing changes for your tenants: they pay the same way in the scharge app, by M-Pesa prompt or pay link, and every payment is matched to the right house.\n\n"
            ."What you get:\n"
            ."- Your rent settled to your own Paybill, bank or M-Pesa number every {$every} hours (".implode(', ', $hours)."), or at once when you press Settle now on Billing.\n"
            ."- Your monthly scharge fee taken from your first collections each month, so there is no separate bill to pay.\n"
            ."- Pay your caretaker, guards and fundis from your collections, and a Sharet Pay business account for sending money abroad.\n"
            ."- After 3 months, a rent advance of up to ".max((array) config('credit.limits', [0]))."% of a month's collections if you need it.\n\n"
            ."Each settlement carries a small transaction charge: what Sharet Pay charges to send it, plus {$markup}%. Every line is on your Billing page, and you get an email each time money lands.\n\n"
            ."Please confirm where you want to be settled (Paybill, bank or M-Pesa number) by replying to this email or in scharge under Integrations. Questions? Just reply.\n\n"
            ."The scharge team";

        return ['subject' => 'Your rent will be settled to you every '.$every.' hours', 'body' => $body];
    }
}
