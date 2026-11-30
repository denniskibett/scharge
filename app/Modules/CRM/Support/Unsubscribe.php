<?php

namespace App\Modules\CRM\Support;

use App\Models\Company;
use Illuminate\Support\Facades\URL;

/**
 * The "Unsubscribe" link in every CRM email to a prospect (cold emails, follow-ups, resends, our answers).
 * A signed URL per company and recipient (no expiry): GET shows a one-button confirm page, POST unsubscribes
 * (Services\UnsubscribeService). The same URL goes in the List-Unsubscribe header for mail apps' own button,
 * which POSTs "List-Unsubscribe=One-Click" (RFC 8058). Unsubscribing sets crm_profile.do_not_email, the same
 * flag a "stop" reply sets, so campaigns, follow-ups and resends skip the company.
 */
class Unsubscribe
{
    public static function url(?Company $company, ?string $email = null): ?string
    {
        if (! $company?->id) {
            return null;
        }
        $email = strtolower(trim((string) ($email ?: $company->email)));

        return URL::signedRoute('site.unsubscribe', array_filter(['company' => $company->id, 'e' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null]));
    }

    /** List-Unsubscribe headers (RFC 2369 + RFC 8058 one-click), or none without a company. */
    public static function headers(?Company $company, ?string $email = null): array
    {
        $url = self::url($company, $email);

        return $url ? ['List-Unsubscribe' => '<'.$url.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : [];
    }

    /** When and how they unsubscribed (crm_profile.unsubscribed), or null. */
    public static function of(Company $company): ?array
    {
        $u = $company->profile('unsubscribed');

        return is_array($u) && ! empty($u['at']) ? $u : null;
    }
}
