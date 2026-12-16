<?php

namespace App\Support;

use App\Mail\StaffSignInCode;
use App\Services\KycLog;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Two-step sign-in for staff (16 Dec 2026): an authenticator app (Google Authenticator, Microsoft Authenticator,
 * 1Password…) gives a 6-digit code that changes every 30 seconds (TOTP, RFC 6238). Backup: a one-time code sent to
 * their email, or by SMS only when they have no email. Eight one-time recovery codes cover a lost phone; a sysadmin
 * can also reset a colleague's. Staff = anyone with a role other than tenant / guest (as App\Http\Middleware\StaffOnly).
 * Web only: the mobile and meter-reader apps keep password sign-in for now.
 * Secret and recovery codes are stored encrypted (users.two_factor_secret, two_factor_recovery_codes); every step is
 * written to the KYC attempt log (App\Services\KycLog, events "2fa.*"), never the code itself.
 */
final class TwoFactor
{
    public const SESSION = 'two_factor_passed_at';

    public const SENT_TTL_MINUTES = 10;

    public const SENT_TRIES = 5;

    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const CUSTOMER_ROLES = ['tenant', 'guest'];

    /** Switched on and the columns exist (the app keeps working before the migration runs). */
    public static function active(): bool
    {
        static $columns = false;
        if (! config('security.staff_two_factor')) {
            return false;
        }

        return $columns = $columns || Schema::hasColumn('users', 'two_factor_confirmed_at');
    }

    public static function isStaff($user): bool
    {
        return $user && $user->getRoleNames()->diff(self::CUSTOMER_ROLES)->isNotEmpty();
    }

    public static function enabled($user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    /** A new secret for setup (kept in the session, unconfirmed, until the first code checks out). */
    public static function newSecret(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::B32[bindec(str_pad($chunk, 5, '0'))], str_split($bits, 5)));
    }

    public static function secret($user): ?string
    {
        return rescue(fn () => $user->two_factor_secret ? decrypt($user->two_factor_secret) : null, null, false);
    }

    /** The code for a secret at a moment (30-second steps). */
    public static function code(string $secret, ?int $time = null): string
    {
        $key = '';
        $bits = implode('', array_map(fn ($c) => str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT), str_split(strtoupper($secret))));
        foreach (str_split($bits, 8) as $byte) {
            strlen($byte) === 8 && $key .= chr(bindec($byte));
        }
        $counter = intdiv($time ?? time(), 30);
        $hash = hash_hmac('sha1', pack('N2', $counter >> 32, $counter & 0xFFFFFFFF), $key, true);
        $o = ord($hash[19]) & 0xF;
        $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** A code is good for its 30 seconds and one step either side (phone clocks drift). */
    public static function verifyCode(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }
        foreach ([-30, 0, 30] as $shift) {
            if (hash_equals(self::code($secret, time() + $shift), $code)) {
                return true;
            }
        }

        return false;
    }

    public static function uri($user, string $secret): string
    {
        return 'otpauth://totp/'.rawurlencode('scharge:'.$user->email).'?secret='.$secret.'&issuer=scharge&digits=6&period=30';
    }

    public static function qrSvg(string $uri): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);
    }

    /** Turn it on after the first good code. Returns the recovery codes, shown once. */
    public static function confirm($user, string $secret): array
    {
        $codes = collect(range(1, 8))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => encrypt(array_map(fn ($c) => hash('sha256', $c), $codes)),
        ])->save();
        KycLog::record('2fa.on', $user);

        return $codes;
    }

    /** A code from the app, a code we sent, or a recovery code (used once). */
    public static function check($user, string $input): bool
    {
        $secret = self::secret($user);
        if ($secret && self::verifyCode($secret, $input)) {
            return true;
        }
        if (self::checkSentCode($user, $input)) {
            return true;
        }
        $hash = hash('sha256', strtoupper(trim($input)));
        $left = rescue(fn () => (array) decrypt($user->two_factor_recovery_codes), [], false);
        if (in_array($hash, $left, true)) {
            $user->forceFill(['two_factor_recovery_codes' => encrypt(array_values(array_diff($left, [$hash])))])->save();
            KycLog::record('2fa.recovery_used', $user, ['left' => count($left) - 1]);

            return true;
        }

        return false;
    }

    /** A one-time code by email, or by SMS when they have no email. Returns where it went. */
    public static function sendCode($user): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put('2fa-code:'.$user->id, ['hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'tries' => 0], now()->addMinutes(self::SENT_TTL_MINUTES));
        if (filled($user->email)) {
            Mail::to($user->email)->send(new StaffSignInCode($user, $code, self::SENT_TTL_MINUTES));
            KycLog::record('2fa.code_sent', $user, ['by' => 'email']);

            return 'your email '.preg_replace('/(?<=.).(?=[^@]*@)/', '•', $user->email);
        }
        if (filled($user->phone)) {
            rescue(fn () => app(\App\Services\SmsService::class)->forCompany(null)
                ->send($user->phone, "scharge staff sign-in code: {$code}. It works for ".self::SENT_TTL_MINUTES.' minutes. Never share it.'));
            KycLog::record('2fa.code_sent', $user, ['by' => 'sms']);

            return 'your phone ending '.substr(preg_replace('/\D/', '', $user->phone), -3);
        }

        return 'nowhere: there is no email or phone on your account. Ask a sysadmin to reset your two-step sign-in';
    }

    public static function checkSentCode($user, string $input): bool
    {
        $key = '2fa-code:'.$user->id;
        $entry = Cache::get($key);
        if (! $entry || $entry['tries'] >= self::SENT_TRIES) {
            return false;
        }
        if (hash_equals($entry['hash'], hash_hmac('sha256', preg_replace('/\D/', '', $input), (string) config('app.key')))) {
            Cache::forget($key);

            return true;
        }
        $entry['tries']++;
        Cache::put($key, $entry, now()->addMinutes(self::SENT_TTL_MINUTES));

        return false;
    }

    public static function reset($user, $by): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        Cache::forget('2fa-code:'.$user->id);
        KycLog::record('2fa.reset', $user, ['by' => $by->id]);
    }
}
