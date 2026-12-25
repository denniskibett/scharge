<?php

namespace App\Support;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * A greeting to every user (emails:christmas): who may get it, who already did, and the signed Unsubscribe link.
 * Unsubscribing stops greetings only; receipts, codes and other account emails still go.
 */
final class Greeting
{
    public const CHRISTMAS = 'christmas-2026';

    /**
     * People still to email: users of a customer company, and tenants. Not CRM contacts (users of a prospect or removed
     * company, or of none), not unverified, not the made-up @tenant.com address a tenant without an email is given
     * (TenantController, PropertyOnboarding; that domain may be someone else's), not switched-off accounts (users.status: 0 = active, 1 = inactive), not opted out, not sent yet.
     */
    public static function audience(string $greeting): Builder
    {
        return User::query()->where(fn ($q) => $q->whereNull('users.status')->orWhere('users.status', 0))
            ->where(fn ($q) => $q
                ->whereExists(fn ($c) => $c->from('companies')->whereColumn('companies.id', 'users.company_id')->where('companies.lifecycle', '!=', 'prospect')->whereNull('companies.deleted_at'))
                ->orWhereExists(fn ($t) => $t->from('tenants')->whereColumn('tenants.user_id', 'users.id')))
            ->whereNotNull('users.email_verified_at')->whereNotNull('users.email')->where('users.email', 'not like', '%@tenant.com')->where('users.email', '!=', '')
            ->whereNotExists(fn ($q) => $q->from('email_opt_outs')->whereColumn('email_opt_outs.user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->from('greeting_sends')->where('greeting', $greeting)->whereColumn('greeting_sends.user_id', 'users.id'));
    }

    /** Lives in a home on scharge (has a tenant record): gets the tenant version, everyone else the company one. */
    public static function tenants(Builder $q, bool $are = true): Builder
    {
        return $q->whereExists(fn ($t) => $t->from('tenants')->whereColumn('tenants.user_id', 'users.id'), 'and', ! $are);
    }

    /** Signed, no expiry. User 0 is the sample link in a test email: it opens the page and changes nothing. */
    public static function unsubscribeUrl(int $userId): string
    {
        return URL::signedRoute('email.unsubscribe', ['user' => $userId]);
    }

    /** Mail apps show their own Unsubscribe button from these (RFC 8058). */
    public static function headers(string $url): array
    {
        return ['List-Unsubscribe' => '<'.$url.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
    }

    public static function optOut(User $user, string $via = 'link'): void
    {
        DB::table('email_opt_outs')->insertOrIgnore(['email' => self::clean((string) $user->email), 'user_id' => $user->id, 'via' => $via, 'created_at' => now()]);
    }

    public static function optedOut(string $email): bool
    {
        return DB::table('email_opt_outs')->where('email', self::clean($email))->exists();
    }

    /** Marks this address as sent before sending. False when it already was, so two runs at once can't both email it. */
    public static function claim(string $greeting, User $user): bool
    {
        return DB::table('greeting_sends')->insertOrIgnore(['greeting' => $greeting, 'email' => self::clean($user->email), 'user_id' => $user->id, 'created_at' => now()]) === 1;
    }

    /** The email did not go out: a later run tries again. */
    public static function release(string $greeting, User $user): void
    {
        DB::table('greeting_sends')->where('greeting', $greeting)->where('email', self::clean($user->email))->delete();
    }

    private static function clean(string $email): string
    {
        return strtolower(trim($email));
    }
}
