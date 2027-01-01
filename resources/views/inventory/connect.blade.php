@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Connect '.$market['label'])
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a></p><h1>Connect {{ $market['label'] }}</h1></div></div>
@include('inventory.partials.nav', ['tab' => 'channels'])
<div class="sheet cal-sheet" data-job-page="Connect {{ $market['label'] }}" data-job-note="{{ $way === 'file' ? 'By file: you carry the numbers over' : 'Nothing is sent before you compare and start' }}" data-then="{{ $way === 'file' ? 'You get a page to fill their stock sheet and take in their orders|Nothing changes at '.$market['label'].' by itself' : ($way === 'app' ? 'You install the app at '.$market['label'].' and come back here|You compare the numbers and choose whose are right|Only then stock is sent' : 'We try the keys, then read your listings|You compare the numbers and choose whose are right|Only then stock is sent') }}">
<x-needs :items="$room" />
@if ($closed)<div class="alert alert--info" role="note" style="margin-bottom:16px"><x-icon name="eye" /><span>{{ $market['label'] }} is off for your customers. You can connect an account of your own to try it. Open it to them under <a class="link" href="{{ route('platform.marketplaces') }}" target="_top">Marketplace access</a>.</span></div>@endif
@if ($way === 'app')
        <ol class="inv-steps">
            <li>{{ $listing !== '' ? 'You go to our app in the Shopify App Store and press Install.' : 'Install the app on a store, from the Dev Dashboard at Shopify.' }}</li>
            <li>Shopify asks whether this tool may read your products and orders and change their stock and prices. Agree. Prices are only changed if you switch that on.</li>
            <li>You come back here by yourself. We read your listings, you compare the numbers, and only when you press Start stock is sent.</li>
        </ol>
        @if ($room === [] && $listing !== '')<div class="form-actions" data-job-keep><a class="btn" href="{{ route('inventory.shopify.store', ['workspace' => $workspace->id]) }}" target="_top">Go to the Shopify App Store</a></div>@endif
        <p class="hint inv-foot">You need no keys. We never see your Shopify password, and we keep no names or addresses of your buyers.</p>
        @if ($keysToo)<p class="hint inv-foot">Only you see this page: your customers still get the form for their own keys. <a class="link" href="{{ route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspace->id, 'by' => 'keys']) }}">Open that form</a></p>@endif
@elseif ($way === 'signin')
        @if ($files->isNotEmpty())<div class="alert alert--warn" role="note" style="margin-bottom:16px"><x-icon name="alert" /><span>You already keep {{ $files->pluck('name')->join(', ', ' and ') }} by file. If it is the same account: upload its last order file first, connect here, press Start, and then disconnect the one by file.</span></div>@endif
        <ol class="inv-steps">
            <li>You go to {{ $market['label'] }} and sign in with the account you sell with.</li>
            <li>{{ $market['label'] }} asks whether this tool may read your listings and orders and set your stock. Agree.</li>
            <li>You come back here. We read your listings, you compare the numbers, and only when you press Start stock is sent.</li>
        </ol>
        @isset($market['about'])<p class="hint inv-foot">{{ $market['about'] }}</p>@endisset
        @if ($room === [])<div class="form-actions" data-job-keep><a class="btn" href="{{ route('inventory.channels.sign-in', ['kind' => $kind, 'workspace' => $workspace->id]) }}" target="_top">Go to {{ $market['label'] }} and sign in</a></div>@endif
        <p class="hint inv-foot">We never see your {{ $market['label'] }} password, and we keep no names or addresses of your buyers. @if ($kind !== 'ebay') Signed in there with another account? Sign out of {{ $market['label'] }} first. @endif</p>
        <p class="hint inv-foot"><a class="link" href="{{ route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspace->id, 'by' => 'file']) }}">Work with files instead</a></p>
        @isset($market['notice'])<p class="hint inv-foot">{{ $market['notice'] }}</p>@endisset
@elseif ($way === 'file')
        @if ($choice)<p class="hint" style="margin-bottom:16px">{{ $market['label'] }} can also be <a class="link" href="{{ route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspace->id]) }}">connected directly</a>. Then stock and orders go by themselves.</p>@endif
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}">@csrf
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
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.store', ['kind' => $kind, 'workspace' => $workspace->id]) }}" autocomplete="off">@csrf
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
