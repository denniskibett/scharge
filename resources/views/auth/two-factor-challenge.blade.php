{{-- Staff two-step sign-in (App\Support\TwoFactor): a code from the authenticator app, a code we send (email, else SMS), or a recovery code. --}}
@extends('home.auth')
@section('robots', 'noindex,nofollow')
@section('title', 'Two-step sign-in | scharge')
@section('description', 'Enter your two-step sign-in code.')

@section('auth_form')
<form class="auth-view" method="POST" action="{{ route('two-factor.verify') }}">
@csrf
<h1>Enter your code.</h1>
<p class="lead">Open your authenticator app and enter the 6-digit code for scharge.</p>

@if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif

<div class="field">
<label for="code">Code</label>
<input id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus
       placeholder="••••••" style="letter-spacing:.3em;font-size:1.25rem;text-align:center" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
@error('code')<p class="auth-error" id="code-error">{{ $message }}</p>@enderror
<p class="auth-foot">No phone? Use one of your recovery codes, or have a code sent to you.</p>
</div>

<button class="btn btn--primary" type="submit">Continue</button>
</form>

<form class="auth-view" method="POST" action="{{ route('two-factor.send') }}" style="margin-top:12px">
@csrf
<p class="auth-foot">Phone not to hand? <button class="link-btn" type="submit">Email me a code</button></p>
</form>

<form method="POST" action="{{ route('logout') }}" style="margin-top:8px">
@csrf
<p class="auth-foot"><button class="link-btn" type="submit">Sign out</button></p>
</form>
@endsection
