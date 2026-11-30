<?php

namespace App\Modules\CRM\Services;

use App\Models\Company;
use App\Modules\CRM\Mail\CrmUnsubscribeNotice;
use Illuminate\Support\Facades\Mail;

/**
 * Someone pressed "Unsubscribe" in one of our CRM emails. Same effect as a "stop" reply (ReplyService):
 * crm_profile.do_not_email is set, so campaigns, follow-ups and resends skip them. The company is not removed.
 * It is logged on the company thread and the account manager and sysadmins get a short note. The prospect
 * gets nothing more from us.
 */
class UnsubscribeService
{
    public function __construct(private ContactService $contacts)
    {
    }

    /** Returns true when this unsubscribed them now, false when they already were (or it was our own test copy). */
    public function unsubscribe(Company $company, ?string $email, string $via = 'link'): bool
    {
        $email = strtolower(trim((string) $email));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        // A staff test copy (crm:campaign --test, crm:follow-up --test) never opts the prospect out.
        if ($email && ReplyService::isOurs($email)) {
            return false;
        }
        $company = $company->fresh() ?? $company;
        $profile = $company->crm_profile ?? [];
        if (! empty($profile['unsubscribed']['at'])) {
            return false;
        }
        $profile['do_not_email'] = true;
        $profile['unsubscribed'] = ['at' => now()->toDateTimeString(), 'email' => $email, 'via' => $via];
        $company->forceFill(['crm_profile' => $profile])->saveQuietly();

        $who = $email ?: ($company->email ?: 'They');
        $this->contacts->log($company, 'note', 'Unsubscribed from emails',
            $who.' pressed Unsubscribe in our email'.($via === 'one-click' ? ' (their mail app\'s unsubscribe button)' : '').'. Campaigns, follow-ups and resends skip them now. Call only if they asked for it.',
            array_filter(['unsubscribe' => true, 'email' => $email, 'via' => $via]));

        $this->notifyTeam($company, $email);

        return true;
    }

    /** A short note to the account manager and sysadmins (staff only: never the prospect). */
    private function notifyTeam(Company $company, ?string $email): void
    {
        // team(): sysadmins, the account manager (and work copy) and CRM_REPLY_CC, all staff addresses.
        $to = array_values(array_filter(ReplyService::team($company), fn ($e) => $e !== $email));
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->send(new CrmUnsubscribeNotice($company, $email));
        } catch (\Throwable $e) {
            report($e); // the unsubscribe stands either way
        }
    }
}
