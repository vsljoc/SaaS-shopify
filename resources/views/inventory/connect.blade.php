@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Connect '.$market['label'])
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a></p><h1>Connect {{ $market['label'] }}</h1></div></div>
@include('inventory.partials.nav', ['tab' => 'channels'])
<div class="sheet cal-sheet" data-job-page="Connect {{ $market['label'] }}" data-job-note="{{ $market['by'] === 'file' ? 'By file: you carry the numbers over' : 'Nothing is sent before you compare and start' }}" data-then="{{ $market['by'] === 'file' ? 'You get a page to fill their stock sheet and take in their orders|Nothing changes at '.$market['label'].' by itself' : 'We try the keys, then read your listings|You compare the numbers and choose whose are right|Only then stock is sent' }}">
@if ($market['by'] === 'file')
        <form method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}">@csrf
        <div data-step="How it works">
        <ol class="inv-steps">
            <li>Download the stock sheet from {{ $kind === 'other' ? 'the marketplace' : $market['label'] }}. Upload it here and you get it back with your numbers filled in.</li>
            <li>Upload that sheet to {{ $kind === 'other' ? 'the marketplace' : $market['label'] }}.</li>
            <li>Upload their order file here. What was sold comes off your stock, and your other stores follow.</li>
        </ol>
        </div>
        <div data-step="Name">
            <div class="field"><label class="label" for="ch-name">Name</label><input class="input" id="ch-name" name="name" maxlength="120" value="{{ old('name', $kind === 'other' ? '' : $market['label']) }}" @required($kind === 'other') data-miss="Which marketplace is it?"><p class="hint">Useful when you have more than one account.</p></div>
        </div>
            <div class="form-actions"><button class="btn">Set up {{ $kind === 'other' ? '' : $market['label'] }}</button></div>
        </form>
@else
        <form method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}" autocomplete="off">@csrf
        <div data-step="Get your keys">
        <ol class="inv-steps">@foreach ($market['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
        </div>
        <div data-step="Enter them here">
            @include('inventory.partials.keys', ['saved' => []])
            <p class="hint">Your keys are stored encrypted and only used to read listings and orders and to set stock. We do not read names or addresses of your buyers.</p>
        </div>
            <div class="form-actions"><button class="btn">Connect {{ $market['label'] }}</button></div>
        </form>
@endif
</div>
@endsection
