{{-- Somebody wants to give the signed-in person a site. $found is null when the link is not for them or is over. --}}
@extends('layouts.auth')
@push('head')
<meta name="referrer" content="no-referrer">
@endpush
@section('title', $found ? 'Take over '.$found->site->store_name : 'Offer not available')
@section('top')
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="auth-linkbtn" type="submit">Log out</button></form>
@endsection
@section('say', 'One login works for every site you own or help run.')
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'dashboard', 'more' => 'Home lists what needs you first: orders to send, products that sold out, a visitor waiting for an answer.'])
@endsection
@section('content')
    @if ($found)
        <h1>Take over {{ $found->site->store_name }}</h1>
        <p>{{ $found->from ?: 'Its owner' }} wants to give you this {{ $found->site->site_type === 'ecommerce' ? 'store' : 'website' }}, with everything in it.</p>
        <div class="panel panel--flat auth-facts"><dl class="dl">
            <dt>Site</dt><dd><strong>{{ $found->site->store_name }}</strong><br>{{ $found->site->platform_host }}</dd>
            <dt>From then on</dt><dd>You are responsible for it: its content, its orders and its customers’ data.</dd>
            <dt>Its plan</dt><dd>Stays with {{ $found->from ?: 'the old owner' }}. Your own plan counts for this site from now on.</dd>
            <dt>Not included</dt><dd>The chatbot, booking pages and stock connected to it. You can connect your own.</dd>
            <dt>Check first</dt><dd>Payment keys and email sending, so that money and mail go where you want.</dd>
            <dt>{{ $found->from ?: 'The old owner' }}</dt><dd>{{ $found->stays ? 'Stays on the team as an admin. You can remove them.' : 'Leaves the team.' }}</dd>
        </dl></div>
        @if ($refusal ?? $errors->first('site'))<div class="alert alert--bad auth-flash" role="alert"><x-icon name="alert" /><span>{{ $refusal ?? $errors->first('site') }}</span></div>@endif
        @unless ($refusal)
        <form method="POST" action="{{ route('handover.accept', ['token' => $token]) }}">@csrf
            <div class="form-actions"><button class="btn btn--action btn--lg" type="submit">Take it over</button><a class="btn btn--ghost btn--lg" href="{{ route('dashboard') }}">Not now</a></div>
        </form>
        @endunless
    @else
        <h1>This offer can’t be used</h1>
        <p>It may be older than seven days, withdrawn, used already, or sent to another email address. You are signed in as {{ auth()->user()->email }}.</p>
        <div class="form-actions"><a class="btn btn--lg" href="{{ route('sites.index') }}">Go to your sites</a></div>
    @endif
@endsection
