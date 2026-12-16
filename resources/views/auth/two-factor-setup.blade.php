{{-- Staff two-step sign-in setup (App\Support\TwoFactor): scan the QR with an authenticator app, enter its code, keep the recovery codes. --}}
@extends('home.auth')
@section('robots', 'noindex,nofollow')
@section('title', 'Two-step sign-in | scharge')
@section('description', 'Set up two-step sign-in for scharge staff pages.')

@section('auth_form')
@if ($codes)
<div class="auth-view">
<h1>Two-step sign-in is on.</h1>
<p class="lead">Keep these recovery codes somewhere safe: a password manager, or printed. Each one works once if you lose your phone. You will not see them again.</p>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px 16px;padding:16px;border-radius:12px;background:var(--white);font:600 .95rem ui-monospace,Menlo,monospace;letter-spacing:.04em">
@foreach ($codes as $c)<span>{{ $c }}</span>@endforeach
</div>
<a class="btn btn--primary" href="{{ redirect()->intended(route('dashboard', absolute: false))->getTargetUrl() }}" style="text-align:center">I saved them: continue</a>
</div>
@else
<form class="auth-view" method="POST" action="{{ route('two-factor.confirm') }}">
@csrf
<h1>Set up two-step sign-in.</h1>
<p class="lead">Staff pages need a second step. Open an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…), scan this code, then enter the 6 digits it shows.</p>

<div style="width:220px;margin:0 auto;padding:8px;border-radius:12px;background:#fff">{!! $qr !!}</div>
<p class="auth-foot" style="text-align:center">Can't scan? Enter this key: <strong style="font-family:ui-monospace,Menlo,monospace;user-select:all">{{ trim(chunk_split($secret, 4, ' ')) }}</strong></p>

<div class="field">
<label for="code">6-digit code from the app</label>
<input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" required autofocus
       placeholder="••••••" style="letter-spacing:.4em;font-size:1.25rem;text-align:center" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
@error('code')<p class="auth-error" id="code-error">{{ $message }}</p>@enderror
</div>

<button class="btn btn--primary" type="submit">Turn on two-step sign-in</button>
</form>

<form method="POST" action="{{ route('logout') }}" style="margin-top:16px">
@csrf
<p class="auth-foot"><button class="link-btn" type="submit">Sign out</button></p>
</form>
@endif
@endsection
