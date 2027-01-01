{{-- The owner of a store agreed at Shopify and looks after several inventories here. Needs $shop, $workspace, $workspaces. --}}
@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Connect '.$shop)
@section('content')
<div class="page-head"><div><h1>Where does {{ $shop }} belong?</h1><p>You look after several inventories. The store will follow the stock of the one you choose.</p></div></div>
<section class="sheet cal-sheet">
    <h2>Choose an inventory</h2>
    <ul class="cal-list">
        @foreach ($workspaces as $w)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ $w->name }}</strong></div>
                <a class="btn btn--secondary" href="{{ route('inventory.shopify.connect', ['workspace' => $w->id]) }}">Connect it here<span class="sr-only">: {{ $w->name }}</span></a></li>
        @endforeach
    </ul>
    <p class="hint inv-foot">Nothing is sent to your store yet. You compare the numbers first and press Start.</p>
</section>
@endsection
