@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'collections'])

@section('title', 'Collections · '.$site->store_name)

@php
    // Design: design/pages/catalogue-collections.html. $collections from SiteCollectionRepository::list().
    $total = count($collections);
    $published = collect($collections)->where('status', 'published')->count();
    $updated = function ($at): string {
        if (! $at) { return '—'; }
        $t = \Illuminate\Support\Carbon::parse($at)->timezone(config('app.timezone'));
        return $t->isToday() ? 'Today, '.$t->format('H:i') : ($t->isYesterday() ? 'Yesterday, '.$t->format('H:i') : $t->format('j M'));
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Collections</h1>
            <p>Hand-picked sets in your own order, like New arrivals or a Wedding edit. Each published collection has its own page in your shop.</p>
        </div>
        @if ($total > 0)
            <div class="page-head__actions"><a class="btn" href="{{ route('sites.collections.create', $site->id) }}" data-job-link="Add a collection"><x-icon name="plus" />Add collection</a></div>
        @endif
    </div>

    @if ($total === 0)
        <div class="empty empty--row">
            <h2>Make your first collection</h2>
            <p>Pick products for an occasion or a season, put them in the order you want, and link the collection from your menu or home page.</p>
            <a class="btn" href="{{ route('sites.collections.create', $site->id) }}" data-job-link="Add a collection"><x-icon name="plus" />Add collection</a>
        </div>
    @else
        <div class="toolbar"><p class="count-line"><span class="num">{{ $total }}</span> {{ \Illuminate\Support\Str::plural('collection', $total) }} · <span class="num">{{ $published }}</span> published, <span class="num">{{ $total - $published }}</span> {{ \Illuminate\Support\Str::plural('draft', $total - $published) }}</p></div>
        <div class="catalog-wrap">
            <table class="table table--catalog table--collections">
                <caption class="sr-only">Collections of {{ $site->store_name }}</caption>
                <thead><tr><th scope="col">Collection</th><th scope="col">Status</th><th scope="col" class="r">Products</th><th scope="col" class="r">Updated</th></tr></thead>
                <tbody>
                    @foreach ($collections as $collection)
                        <tr>
                            <td class="c-id"><div class="id-cell">
                                @if ($collection['thumb'])
                                    <img class="thumb" src="{{ $collection['thumb'] }}" alt="" width="64" height="44" loading="lazy">
                                @else
                                    <span class="thumb thumb--empty" aria-hidden="true"><x-catalogue-icon name="image" /></span>
                                @endif
                                <div><a class="row-link" href="{{ route('sites.collections.edit', [$site->id, $collection['id']]) }}" data-job-link>{{ $collection['name'] }}</a><span>/collections/{{ $collection['slug'] }}</span></div>
                            </div></td>
                            <td class="c-status" data-label="Status">@if ($collection['status'] === 'published')<span class="badge badge--ok">Published</span>@else<span class="badge">Draft</span>@endif</td>
                            <td class="c-count r" data-label="Products">@if ($collection['products'] === 0)<span class="cat-dash">0 products</span>@else{{ $collection['products'] }} {{ \Illuminate\Support\Str::plural('product', $collection['products']) }}@endif</td>
                            <td class="c-upd r" data-label="Updated">{{ $updated($collection['updated_at']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="aside-note"><x-icon name="info" /><span>Products show in each collection in the order you set on its page. Add a product to collections from the product's own form too.</span></p>
    @endif
@endsection
