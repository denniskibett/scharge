@extends('home.layout')
@section('robots', 'noindex,nofollow')
@section('title', ($done ? 'You\'re unsubscribed' : 'Unsubscribe').' | scharge')
@section('description', 'Stop emails from scharge.')

@php($name = preg_replace('/\s*\([^()]*\)\s*$/', '', $company->name))
@section('content')
<section class="section section--blush">
<div class="wrap" style="max-width:560px">
<div class="stack" style="gap:16px;background:#fff;border-radius:18px;padding:28px;text-align:center">
@if ($done)
    <span class="label">scharge emails</span>
    <h1 style="font-size:1.6rem">You're unsubscribed</h1>
    <p class="lead">We won't email {{ $email ?: $name }} again. Sorry for the bother.</p>
    <p class="muted small">Changed your mind? Write to sales@sharet.africa any time.</p>
@else
    <span class="label">scharge emails</span>
    <h1 style="font-size:1.6rem">Stop emails from scharge?</h1>
    <p class="lead">Press the button and we won't email {{ $email ?: $name }} again.</p>
    <form method="POST" action="{{ $action }}" onsubmit="this.querySelector('button').disabled=true">
        <button class="btn btn--primary" style="font-size:1.1rem;padding:16px 36px">Unsubscribe</button>
    </form>
@endif
</div>
</div>
</section>
@endsection
