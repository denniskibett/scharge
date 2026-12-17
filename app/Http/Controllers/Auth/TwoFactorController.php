<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\KycLog;
use App\Support\TwoFactor;
use Illuminate\Http\Request;

/** Staff two-step sign-in (App\Support\TwoFactor): set up the authenticator app, enter a code, reset a colleague's. */
class TwoFactorController extends Controller
{
    public function setup(Request $request)
    {
        $user = $request->user();
        if (TwoFactor::enabled($user)) {
            return redirect()->route('two-factor.challenge');
        }
        $secret = $request->session()->get('two_factor_setup') ?? tap(TwoFactor::newSecret(), fn ($s) => $request->session()->put('two_factor_setup', $s));

        return view('auth.two-factor-setup', ['secret' => $secret, 'qr' => TwoFactor::qrSvg(TwoFactor::uri($user, $secret)), 'codes' => null]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:12']);
        $secret = $request->session()->get('two_factor_setup');
        if (TwoFactor::enabled($request->user())) {
            return redirect()->route('two-factor.challenge');
        }
        if (! $secret || ! TwoFactor::verifyCode($secret, $request->input('code'))) {
            KycLog::record('2fa.setup_wrong', $request->user());

            return back()->withErrors(['code' => 'That code is not right. Check the time on your phone is set automatically, then try the newest code.']);
        }
        $codes = TwoFactor::confirm($request->user(), $secret);
        $request->session()->forget('two_factor_setup');
        $request->session()->put(TwoFactor::SESSION, now()->timestamp);

        return view('auth.two-factor-setup', ['secret' => null, 'qr' => null, 'codes' => $codes]);
    }

    public function challenge(Request $request)
    {
        if (! TwoFactor::enabled($request->user())) {
            return redirect()->route('two-factor.setup');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);
        $user = $request->user();
        if (! TwoFactor::enabled($user)) {
            return redirect()->route('two-factor.setup');
        }
        if (! TwoFactor::check($user, $request->input('code'))) {
            KycLog::record('2fa.wrong', $user);

            return back()->withErrors(['code' => 'That code is not right. Try the newest code from your app.']);
        }
        $request->session()->regenerate();
        $request->session()->put(TwoFactor::SESSION, now()->timestamp);
        KycLog::record('2fa.ok', $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** Phone not to hand: a code by email (SMS only without an email). */
    public function send(Request $request)
    {
        $where = TwoFactor::sendCode($request->user());

        return back()->with('status', 'We sent a code to '.$where.'. It works for '.TwoFactor::SENT_TTL_MINUTES.' minutes.');
    }

    /** A sysadmin resets a colleague's two-step sign-in (lost phone and recovery codes). Never their own. */
    public function reset(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor->hasRole('sysadmin'), 403, 'Only a sysadmin can reset two-step sign-in.');
        abort_if($user->is($actor), 403, 'Another sysadmin resets yours.');
        TwoFactor::reset($user, $actor);
        $message = "{$user->name} will set up two-step sign-in again at their next sign-in.";

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }
}
