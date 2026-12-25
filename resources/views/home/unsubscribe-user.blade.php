{{-- Unsubscribe from greeting emails (App\Http\Controllers\EmailUnsubscribeController). CRM prospects use home.unsubscribe. --}}
@extends('home.layout')
@section('robots', 'noindex,nofollow')
@section('title', ($done ? 'You\'re unsubscribed' : 'Unsubscribe').' | scharge')
@section('description', 'Stop greeting emails from scharge.')

@section('content')
<section class="section section--blush">
<div class="wrap" style="max-width:560px">
<div class="stack" style="gap:16px;background:#fff;border-radius:18px;padding:28px;text-align:center">
    <span class="label">scharge emails</span>
@if ($done)
    <h1 style="font-size:1.6rem">You're unsubscribed</h1>
    <p class="lead">We won't send you greetings again. Bills, receipts and codes still come.</p>
@else
    <h1 style="font-size:1.6rem">Stop greeting emails?</h1>
    <p class="lead">We'll stop sending you greetings. Bills, receipts and codes still come.</p>
    <form method="POST" action="{{ $action }}">
        <button class="btn btn--primary" style="font-size:1.1rem;padding:16px 36px">Unsubscribe</button>
    </form>
@endif
</div>
</div>
</section>
@endsection
