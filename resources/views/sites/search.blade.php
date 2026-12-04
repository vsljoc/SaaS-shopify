{{--
    Store search (design/pages/store-search.html). From StorefrontCatalogueController::search:
    $q (cleaned words), $listing (ProductListing::run, or null when nothing was typed),
    $suggestions (categories to browse), $newest (cards for the empty states), $currentUrl.
--}}
@extends('layouts.storefront')
@use('App\Site\Catalogue\ProductCard')
@use('Illuminate\Support\Str')

@php
    $editorial = \App\Site\Sections\SectionView::tpl($ctx) === 'editorial';
    $noun = $editorial ? 'piece' : 'product';
    $total = $listing ? (int) $listing['total'] : 0;
    $found = $listing && (int) $listing['unfiltered'] > 0;
    $placeholder = $editorial ? 'Search the shop by name, colour or size' : 'Search by name, colour, size or code';
@endphp

@section('title', $q !== '' ? 'Search: '.$q : 'Search')

@section('content')
<div class="cat-page">
    <div class="wrap">
        <div class="cat-search-head">
            <h1 class="display cat-title">@if ($q === '')Search the shop @elseif ($found)Results for “{{ $q }}” @else Nothing matches “{{ $q }}”@endif</h1>
            <form class="cat-searchbox" role="search" action="{{ $ctx->pageUrl('search') }}" method="get">
                <label class="sf-search"><span class="sr-only">Search the shop</span><x-icon name="search" class="" /><input class="sf-input" type="search" name="q" value="{{ $q }}" maxlength="{{ \App\Site\Catalogue\ProductSearch::MAX_LENGTH }}" placeholder="{{ $placeholder }}" autocomplete="off"@if ($q === '') autofocus @endif></label>
                <button class="sf-btn" type="submit">Search</button>
            </form>
            @if ($found)<p class="cat-count" role="status">{{ $total }} {{ Str::plural($noun, $total) }} {{ $total === 1 ? 'matches' : 'match' }} “{{ $q }}”</p>@endif
        </div>

        @if ($found)
            @include('sites.catalogue.results', ['noun' => $noun, 'tree' => null])
        @else
            <div class="cat-layout">
                <div class="sf-empty cat-empty">
                    @if ($q !== '')
                        <h2>Try fewer or different words</h2>
                        <ul class="cat-tips">
                            <li>Search looks at names, short descriptions, tags, categories, colours, sizes and product codes.</li>
                            <li>Check the spelling, or try a single word.</li>
                        </ul>
                    @else
                        <h2>What are you looking for?</h2>
                        <p>Type a name, a colour, a size or a product code.</p>
                    @endif
                    @if ($suggestions !== [])
                        <div class="cat-suggest">
                            <h3>Or browse a category</h3>
                            <ul class="cat-chips" role="list">@foreach ($suggestions as $s)<li><a class="cat-chip" href="{{ $s['url'] }}">{{ $s['label'] }}</a></li>@endforeach</ul>
                        </div>
                    @endif
                </div>
                @if ($newest->isNotEmpty())
                    <section aria-labelledby="new-in-title">
                        <div class="sf-head"><h2 class="sf-h2 display cat-subtitle" id="new-in-title">New in</h2><a class="tpl-textlink" href="{{ $ctx->pageUrl('shop') }}">See everything</a></div>
                        <ul class="sf-grid" role="list">
                            @foreach ($newest as $product)
                                @include('sites.catalogue.card', ['card' => ProductCard::make($product, $ctx), 'excerpt' => $editorial])
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
