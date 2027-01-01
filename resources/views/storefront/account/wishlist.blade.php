{{-- Products a shopper saved for later. --}}
@extends('layouts.storefront')
@section('title', 'Saved for later')
@section('content')
<div class="sf-page"><div class="wrap">
    <h1 class="sf-page__title display">Saved for later</h1>
    <div class="sf-account">
        @include('storefront.partials.account-nav', ['current' => 'wishlist'])
        <div class="sfc-stack">
            @if (session('success'))<p class="sf-alert sf-alert--ok" role="status">{{ session('success') }}</p>@endif
            @if ($products->isEmpty())
                <div class="sf-empty sfc-empty"><h2>Nothing saved yet</h2><p>Press “Save for later” on a product you like, and it waits for you here.</p><a class="sf-btn sfc-empty-action" href="{{ url('/shop') }}">Go to the shop</a></div>
            @else
                <ul class="sfc-saved" role="list">@foreach ($products as $p)
                    <li><div><a class="sf-link" href="{{ $p['url'] }}">{{ $p['name'] }}</a><span class="sfc-fine">{{ $p['price'] }}@unless ($p['in_stock']), sold out at the moment @endunless</span></div>
                    <form method="POST" action="{{ route('storefront.wishlist.destroy', $p['id']) }}">@csrf @method('DELETE')<button class="sf-btn sf-btn--ghost" type="submit">Remove<span class="sr-only"> {{ $p['name'] }}</span></button></form></li>
                @endforeach</ul>
            @endif
        </div>
    </div>
</div></div>
@endsection
