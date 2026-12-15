<?php

namespace App\Modules\CRM\Support;

use App\Modules\CRM\Models\CrmFollowUp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Why CRM emails are or are not going out (owner, 1 Dec 2026: "why do we keep failing to send"). Run on weekdays at
 * 10:30 Nairobi: when no campaign or follow-up email has gone out today, the reports address and sysadmins get one
 * email saying exactly why (nobody left to email, bounce brake, mail errors), with the numbers to act on.
 */
class MailHealth
{
    /** @return array{sent: int, fresh: int, follow_ups_due: int, no_email: int, with_site: int, bounce: ?string, errors: int, reasons: string[]} */
    public static function check(): array
    {
        $start = now('Africa/Nairobi')->startOfDay()->utc();
        $sent = CrmFollowUp::where('type', 'email')->where('status', 'done')->where('done_at', '>=', $start)
            ->where(fn ($q) => $q->where('title', 'like', 'Cold email:%')->orWhereNotNull('details->follow_up_of')->orWhere('notes', 'like', 'Follow-up%'))->count();
        $fresh = EmailTracking::ready(\App\Models\Company::withoutGlobalScopes()->newQuery())->count();
        $due = FollowUpEmail::due(4)->count();
        $prospects = DB::table('companies')->where('lifecycle', 'prospect')
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('companies', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'));
        $noEmail = (clone $prospects)->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->count();
        $withSite = (clone $prospects)->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->whereNotNull('domain')->where('domain', '!=', '')->count();
        $todays = CrmFollowUp::where('type', 'email')->whereNotNull('details->campaign')->where('created_at', '>=', $start)->whereNotNull('details->delivery')->get(['details']);
        $bounced = $todays->filter(fn ($e) => $e->detail('delivery') === 'bounced')->count();
        $bounce = $todays->count() >= 40 && $bounced / $todays->count() * 100 > 10 ? sprintf('%d of %d emails bounced today: the campaigns stopped for the day.', $bounced, $todays->count()) : null;
        $log = storage_path('logs/crm-campaigns.log');
        $tail = is_file($log) ? implode('', array_slice(file($log), -200)) : '';
        preg_match_all('/(\d+) failed/', $tail, $m);
        $errors = array_sum(array_map('intval', $m[1] ?? []));

        $reasons = [];
        if ($fresh === 0) {
            $reasons[] = "Nobody new to email: every prospect with an email address has had its first email. {$noEmail} prospects have no email address ({$withSite} of them have a website we can read for one).";
        }
        if ($due === 0) {
            $reasons[] = 'No follow-ups due: everyone emailed 4+ working days ago has had their follow-up.';
        }
        if ($bounce) {
            $reasons[] = $bounce;
        }
        if ($errors > 0) {
            $reasons[] = "{$errors} emails failed to send in the latest runs (mail server errors): check storage/logs/crm-campaigns.log.";
        }

        return ['sent' => $sent, 'fresh' => $fresh, 'follow_ups_due' => $due, 'no_email' => $noEmail, 'with_site' => $withSite, 'bounce' => $bounce, 'errors' => $errors, 'reasons' => $reasons];
    }

    /** Weekday check: tell the team when nothing went out today, and why. */
    public static function alert(): void
    {
        $h = self::check();
        // Only worth an email when there was something to send (owner's call, 15 Dec 2026): nobody to email is not news.
        if ($h['sent'] > 0 || ($h['fresh'] + $h['follow_ups_due']) === 0) {
            return;
        }
        $to = array_values(array_unique(array_filter(array_merge(
            [config('crm.reports_to', env('CRM_REPORTS_TO', 'kibettdennis@gmail.com'))],
            DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', 'sysadmin')->pluck('users.email')->all()
        ), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $body = "No CRM emails have gone out today (by 10:30 Nairobi).\n\nWhy:\n- ".implode("\n- ", $h['reasons'] ?: ['No reason found: the send jobs may not be running (check the scheduler cron).'])
            ."\n\nNumbers: {$h['fresh']} prospects ready for a first email, {$h['follow_ups_due']} follow-ups due, {$h['no_email']} prospects without an email ({$h['with_site']} with a website).\n\n"
            .rtrim((string) config('app.url'), '/').'/crm/campaigns';
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject('scharge: no CRM emails sent today, and why'));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
