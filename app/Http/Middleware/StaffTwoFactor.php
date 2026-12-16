<?php

namespace App\Http\Middleware;

use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff sign in to the web app in two steps (App\Support\TwoFactor): no authenticator yet → set it up first; set up
 * → enter a code once per sign-in, on any page behind sign-in. Tenants and guests are never asked. Runs after the email-code check, so a new
 * person confirms their email first. Sign-out, the two-step pages and the email-code pages pass; the API and the
 * mobile apps are a different middleware group and are not affected.
 */
class StaffTwoFactor
{
    private const OPEN = ['two-factor.*', 'email-code.*', 'logout', 'login', 'password.*', 'verification.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs(...self::OPEN) || ! TwoFactor::active() || ! TwoFactor::isStaff($user)
            || ! $this->signedInPage($request) || $request->session()->get(TwoFactor::SESSION)) {
            return $next($request);
        }
        $on = TwoFactor::enabled($user);
        $to = route($on ? 'two-factor.challenge' : 'two-factor.setup');
        if ($request->expectsJson()) {
            return response()->json(['message' => $on ? 'Enter your two-step sign-in code first.' : 'Set up two-step sign-in first.', 'redirect' => $to], 403);
        }
        $request->isMethod('GET') && $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->to($to);
    }

    /** Pages behind sign-in (the public website stays open to a signed-in staff member). */
    private function signedInPage(Request $request): bool
    {
        $route = $request->route();

        return $route && collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')));
    }
}
