@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Connect '.$market['label'])
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a></p><h1>Connect {{ $market['label'] }}</h1></div></div>
@include('inventory.partials.nav', ['tab' => 'channels'])
<div class="inv-two">
@if ($market['by'] === 'file')
    <section class="sheet cal-sheet">
        <h2>How it works</h2>
        <ol class="inv-steps">
            <li>Download the stock sheet from {{ $kind === 'other' ? 'the marketplace' : $market['label'] }}. Upload it here and you get it back with your numbers filled in.</li>
            <li>Upload that sheet to {{ $kind === 'other' ? 'the marketplace' : $market['label'] }}.</li>
            <li>Upload their order file here. What was sold comes off your stock, and your other stores follow.</li>
        </ol>
    </section>
    <section class="sheet cal-sheet">
        <h2>Set it up</h2>
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}">@csrf
            <div class="field"><label class="label" for="ch-name">Name</label><input class="input" id="ch-name" name="name" maxlength="120" value="{{ old('name', $kind === 'other' ? '' : $market['label']) }}" @required($kind === 'other')><p class="hint">Useful when you have more than one account.</p></div>
            <div class="form-actions"><button class="btn">Set up {{ $kind === 'other' ? '' : $market['label'] }}</button></div>
        </form>
    </section>
@else
    <section class="sheet cal-sheet">
        <h2>Get your keys</h2>
        <ol class="inv-steps">@foreach ($market['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
    </section>
    <section class="sheet cal-sheet">
        <h2>Enter them here</h2>
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}" autocomplete="off">@csrf
            @include('inventory.partials.keys', ['saved' => []])
            <p class="hint">Your keys are stored encrypted and only used to read listings and orders and to set stock. We do not read names or addresses of your buyers.</p>
            <div class="form-actions"><button class="btn">Connect {{ $market['label'] }}</button></div>
        </form>
    </section>
@endif
</div>
@endsection
