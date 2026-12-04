@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'products'])

@section('title', 'Products · '.$site->store_name)

@php
    // Design: design/pages/products.html and products--empty.html. The list is every product,
    // newest first (the repository has no search, filter or paging).
    $total = $products->count();
    $published = $products->where('status', 'published')->count();
    $drafts = $total - $published;
    $updated = function ($at): string {
        if (! $at) { return '—'; }
        // Raw column value: the tenant connection is closed by now, so the date cast cannot run.
        $t = \Illuminate\Support\Carbon::parse($at, 'UTC')->timezone(config('app.timezone'));
        return $t->isToday() ? 'Today, '.$t->format('H:i') : ($t->isYesterday() ? 'Yesterday, '.$t->format('H:i') : $t->format('j M'));
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Products</h1>
            <p>Published products show in your shop. Drafts stay private until you publish them.</p>
        </div>
        @if ($total > 0)
            <div class="page-head__actions"><a class="btn" href="{{ route('sites.products.create', $site->id) }}"><x-icon name="plus" />Add product</a></div>
        @endif
    </div>

    @if ($total > 0)
        <div class="toolbar">
            <p class="count-line"><span class="num">{{ $total }}</span> {{ \Illuminate\Support\Str::plural('product', $total) }} · <span class="num">{{ $published }}</span> published, <span class="num">{{ $drafts }}</span> {{ \Illuminate\Support\Str::plural('draft', $drafts) }} · newest first</p>
        </div>
    @endif

    <div class="catalog-wrap">
        <table class="table table--catalog table--products{{ $total === 0 ? ' table--empty' : '' }}">
            <caption class="sr-only">All products in {{ $site->store_name }}, newest first</caption>
            <thead><tr><th scope="col">Product</th><th scope="col">Status</th><th scope="col" class="r">Price</th><th scope="col" class="r">Stock</th><th scope="col" class="r">Updated</th></tr></thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td class="c-id"><div class="id-cell">
                            @if ($product->image_path)
                                <img class="thumb" src="{{ asset('storage/'.$product->image_path) }}" alt="" width="48" height="48" loading="lazy">
                            @else
                                <span class="thumb thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                            @endif
                            <div><a class="row-link" href="{{ route('sites.products.edit', [$site->id, $product->id]) }}">{{ $product->name }}</a><span>/products/{{ $product->slug }}@unless($product->image_path) · no picture @endunless</span></div>
                        </div></td>
                        <td class="c-status" data-label="Status">
                            @if ($product->status === 'published')<span class="badge badge--ok">Published</span>@else<span class="badge">Draft</span>@endif
                        </td>
                        <td class="c-price r" data-label="Price">{{ \App\Support\Money::format($product->price_minor, $product->currency ?? 'INR') }}</td>
                        <td class="c-stock r" data-label="Stock">@if ((int) $product->stock_quantity === 0)<span class="stock-out">0 left</span>@else{{ number_format($product->stock_quantity) }} left @endif</td>
                        <td class="c-upd r" data-label="Updated">{{ $updated($product->getRawOriginal('updated_at')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                        <div class="empty empty--row">
                            <h2>Add your first product</h2>
                            <p>Give it a name, a price in rupees and a picture. Keep it as a draft while you write the description, then publish it to put it in your shop.</p>
                            <a class="btn" href="{{ route('sites.products.create', $site->id) }}"><x-icon name="plus" />Add product</a>
                        </div>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($total === 0 || $published === 0)
        <p class="aside-note"><x-icon name="info" /><span>Until a product is published, the collection on your homepage reads “Catalogue coming soon” with your contact email.</span></p>
    @endif
@endsection
