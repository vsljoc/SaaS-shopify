{{-- The owner of a store agreed at Shopify and also looks after the inventory of other people. Needs $shop, $workspace, $workspaces. --}}
@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Connect '.$shop)
@section('content')
<div class="page-head"><div><h1>Where does {{ $shop }} belong?</h1><p>You also look after the stock of somebody else. The store will follow the stock of the person you choose.</p></div></div>
<section class="sheet cal-sheet">
    <h2>Whose stock?</h2>
    <ul class="cal-list">
        @foreach ($workspaces as $w)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ (int) $w->owner_id === (int) auth()->id() ? 'Yours' : $w->name }}</strong></div>
                <a class="btn btn--secondary" href="{{ route('inventory.shopify.connect', ['workspace' => $w->id]) }}">Connect it here<span class="sr-only">: {{ $w->name }}</span></a></li>
        @endforeach
    </ul>
    <p class="hint inv-foot">Nothing is sent to your store yet. You compare the numbers first and press Start.</p>
</section>
@endsection
