{{-- An AI app asks to be connected by sign-in (McpSignInController). $client->name is what the app calls itself. --}}
@extends('layouts.auth')
@section('title', 'Connect '.$client->name)
@section('say', 'You decide what it may do.')
@section('aside_label', 'What a connected app can never do')
@section('aside')
    <div class="mcp-never">
        <p><strong>No connected app can</strong></p>
        <ul>
            <li>change orders, inventory or your wallet</li>
            <li>see payout details, payment keys or your password</li>
            <li>open sites or templates of other people</li>
        </ul>
        <p>You can remove it at any time under Connect AI.</p>
    </div>
@endsection
@section('content')
    <h1>Connect {{ $client->name }}?</h1>
    <p>It asks to work on your sites on {{ config('platform.name') }}. Continue only if you just started this yourself.</p>
    <div class="panel panel--flat auth-facts">
        <dl class="dl">
            <dt>App</dt><dd><strong>{{ $client->name }}</strong><br>@if ($client->site)Published by {{ $client->site }}@else The app gave this name itself. Nobody checked it.@endif</dd>
            <dt>Access goes to</dt><dd><strong>{{ $place }}</strong></dd>
            <dt>Signed in as</dt><dd>{{ $user->email }}</dd>
        </dl>
    </div>
    @if ($onComputer)
        <div class="alert alert--warn auth-flash" role="note"><x-icon name="info" /><span>Any program on this computer could ask this in the name of {{ $client->name }}. If you did not just press “connect” or “log in” in it, choose “Do not connect”.</span></div>
    @elseif (! $client->site)
        <div class="alert alert--warn auth-flash" role="note"><x-icon name="info" /><span>Check that you know <strong>{{ $place }}</strong>. If not, choose “Do not connect”.</span></div>
    @endif
    <x-needs :items="$room" />
    <form method="POST" action="{{ $action }}">@csrf
        @includeWhen($room === [], 'mcp.partials.rights', ['who' => 'The app'])
        <div class="form-actions">
            @if ($room === [])<button class="btn btn--action btn--lg" type="submit" name="decision" value="approve">Connect</button>@endif
            <button class="btn btn--ghost btn--lg" type="submit" name="decision" value="deny" formnovalidate>Do not connect</button>
        </div>
    </form>
    <form class="auth-wrong" method="POST" action="{{ route('logout') }}">@csrf
        <span>Not your account?</span> <button class="auth-linkbtn" type="submit">Log out</button> <span>and start again in the app.</span>
    </form>
@endsection
