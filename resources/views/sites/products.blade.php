@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'products'])

@section('title', 'Products · '.$site->store_name)

@php
    // Design: design/pages/catalogue-products.html. $list from SiteProductRepository::paginate().
    $rows = $list['rows'];
    $all = $list['counts']['all'];
    $published = $list['counts']['published'];
    $drafts = $all - $published;
    $filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['category'] > 0 || $filters['stock'] !== '';
    $treeById = collect($list['tree'])->keyBy('id');
    $updated = function ($at): string {
        if (! $at) { return '—'; }
        $t = \Illuminate\Support\Carbon::parse($at)->local();
        return $t->isToday() ? 'Today, '.$t->format('H:i') : ($t->isYesterday() ? 'Yesterday, '.$t->format('H:i') : $t->format('j M'));
    };
    $pageUrl = fn (int $page) => request()->fullUrlWithQuery(['page' => $page > 1 ? $page : null]);
    $stockLabels = ['in' => 'in stock', 'low' => 'running low', 'out' => 'sold out'];
    $describe = [];
    if ($filters['q'] !== '') { $describe[] = '“'.$filters['q'].'”'; }
    if ($filters['status'] !== '') { $describe[] = $filters['status'] === 'published' ? 'published' : 'drafts'; }
    if ($filters['stock'] !== '') { $describe[] = $stockLabels[$filters['stock']]; }
    if ($filters['category'] > 0 && $treeById->has($filters['category'])) { $describe[] = 'in '.$treeById[$filters['category']]['name']; }
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Products</h1>
            <p>Published products show in your shop. Drafts stay private until you publish them.</p>
        </div>
        @if ($all > 0)
            <div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('sites.products.import', $site->id) }}">Import</a><a class="btn" href="{{ route('sites.products.create', $site->id) }}" data-job-link="Add a product"><x-icon name="plus" />Add product</a></div>
        @endif
    </div>


    @if (($list['counts']['samples'] ?? 0) > 0)
        <div class="alert alert--info sample-note" role="status">
            <p><strong>{{ ($list['counts']['samples'] ?? 0) }} sample {{ \Illuminate\Support\Str::plural('product', ($list['counts']['samples'] ?? 0)) }} from your template</strong> make the site look ready. Edit them into your own, or remove them all when you have added yours.</p>
            <form method="POST" action="{{ route('sites.samples.destroy', $site->id) }}" data-confirm="They came with your template. Your own products stay." data-confirm-title="Remove {{ ($list['counts']['samples'] ?? 0) }} sample {{ \Illuminate\Support\Str::plural('product', ($list['counts']['samples'] ?? 0)) }}?" data-confirm-danger data-confirm-ok-label="Remove samples">
                @csrf @method('DELETE')
                <button class="btn btn--secondary btn--sm" type="submit">Remove samples</button>
            </form>
        </div>
    @endif

    @if ($all > 0)
        <form class="cat-filters" method="get" action="{{ route('sites.products', $site->id) }}" role="search" aria-label="Find products">
            <div class="field cat-filters__search">
                <label class="label" for="q">Search</label>
                <div class="cat-filters__box"><x-icon name="search" /><input class="input" type="search" id="q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Name, SKU or tag" autocomplete="off"></div>
            </div>
            <div class="field">
                <label class="label" for="status">Status</label>
                <select class="select" id="status" name="status">
                    <option value="">All</option>
                    <option value="published" @selected($filters['status'] === 'published')>Published</option>
                    <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                </select>
            </div>
            <div class="field">
                <label class="label" for="category">Category</label>
                <select class="select" id="category" name="category">
                    <option value="">All categories</option>
                    @foreach ($list['tree'] as $category)
                        <option value="{{ $category['id'] }}" @selected($filters['category'] === $category['id'])>{{ str_repeat('— ', $category['depth']) }}{{ $category['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="label" for="stock">Stock</label>
                <select class="select" id="stock" name="stock">
                    <option value="">Any</option>
                    <option value="in" @selected($filters['stock'] === 'in')>In stock</option>
                    <option value="low" @selected($filters['stock'] === 'low')>Running low</option>
                    <option value="out" @selected($filters['stock'] === 'out')>Sold out</option>
                </select>
            </div>
            <div class="cat-filters__go"><button class="btn btn--secondary" type="submit" data-no-pending>Show</button></div>
        </form>

        @if ($filtered)
            <p class="cat-chips">
                @if ($list['total'] > 0)
                    <span>Showing <span class="num">{{ $list['from'] }}–{{ $list['to'] }}</span> of <span class="num">{{ $list['total'] }}</span> {{ \Illuminate\Support\Str::plural('product', $list['total']) }}, {{ implode(', ', $describe) }}</span>
                @else
                    <span>No products match {{ implode(', ', $describe) }}</span>
                @endif
                <a href="{{ route('sites.products', $site->id) }}">Clear filters</a>
            </p>
        @else
            <div class="toolbar"><p class="count-line"><span class="num">{{ $all }}</span> {{ \Illuminate\Support\Str::plural('product', $all) }} · <span class="num">{{ $published }}</span> published, <span class="num">{{ $drafts }}</span> {{ \Illuminate\Support\Str::plural('draft', $drafts) }} · newest first</p></div>
        @endif
    @endif

    @if ($rows !== [])
        <div class="catalog-wrap">
            <table class="table table--catalog table--catalogue">
                <caption class="sr-only">Products in {{ $site->store_name }}, newest first</caption>
                <thead><tr><th scope="col">Product</th><th scope="col">Status</th><th scope="col" class="r">Price</th><th scope="col" class="r">Variants</th><th scope="col" class="r">Stock</th><th scope="col" class="r">Updated</th></tr></thead>
                <tbody>
                    @foreach ($rows as $product)
                        @php
                            $mrp = $product['compare_at_minor'];
                            $off = $mrp && $mrp > $product['price_minor'] ? (int) round((1 - $product['price_minor'] / $mrp) * 100) : null;
                        @endphp
                        <tr>
                            <td class="c-id"><div class="id-cell">
                                @if ($product['thumb'])
                                    <img class="thumb" src="{{ $product['thumb'] }}" alt="" width="48" height="48" loading="lazy">
                                @else
                                    <span class="thumb thumb--empty" aria-hidden="true"><x-catalogue-icon name="image" /></span>
                                @endif
                                <div>
                                    <a class="row-link" href="{{ route('sites.products.edit', [$site->id, $product['id']]) }}" data-job-link>{{ $product['name'] }}</a>
                                    <span>/products/{{ $product['slug'] }}@unless($product['thumb']) · no picture @endunless</span>
                                    @if ($product['category'])<span class="cat-path">{{ $product['category'] }}</span>@endif
                                </div>
                            </div></td>
                            <td class="c-status" data-label="Status">
                                @if ($product['status'] === 'published')<span class="badge badge--ok">Published</span>@else<span class="badge">Draft</span>@endif
                                @if ($product['sample'] ?? false)<span class="badge badge--warn" title="From your template. Replace it with your own product or remove all samples.">Sample</span>@endif
                                <span class="cat-varcount">{{ $product['variants'] }} {{ \Illuminate\Support\Str::plural('variant', $product['variants']) }}</span>
                            </td>
                            <td class="c-price r" data-label="Price">{{ \App\Support\Money::format($product['price_minor'], $product['currency']) }}@if ($off !== null)<span class="cat-note"><s class="cat-was">{{ \App\Support\Money::format($mrp, $product['currency']) }}</s> {{ $off }}% off</span>@endif</td>
                            <td class="c-var r" data-label="Variants">{{ $product['variants'] }}</td>
                            <td class="c-stock r" data-label="Stock">
                                @if ($product['stock'] <= 0)
                                    <span class="cat-out">Sold out</span>
                                @elseif ($product['active_variants'] <= 1 && $product['stock'] <= \App\Support\Stock::LOW)
                                    <span class="cat-low">Only {{ $product['stock'] }} left</span>
                                @else
                                    {{ number_format($product['stock']) }} in stock
                                    @if ($product['sold_out_variants'] > 0)
                                        <span class="cat-note cat-out">{{ $product['sold_out_variants'] }} of {{ $product['active_variants'] }} sold out</span>
                                    @elseif ($product['low_variants'] > 0)
                                        <span class="cat-note cat-low">{{ $product['low_variants'] }} running low</span>
                                    @endif
                                @endif
                            </td>
                            <td class="c-upd r" data-label="Updated">{{ $updated($product['updated_at']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($list['last_page'] > 1)
            <nav class="cat-pages" aria-label="Pages">
                <span>Page {{ $list['page'] }} of {{ $list['last_page'] }}</span>
                <div>
                    @if ($list['page'] > 1)
                        <a href="{{ $pageUrl($list['page'] - 1) }}" rel="prev"><x-catalogue-icon name="left" /><span class="sr-only">Previous page</span></a>
                    @endif
                    @foreach (range(1, $list['last_page']) as $n)
                        @if ($n === 1 || $n === $list['last_page'] || abs($n - $list['page']) <= 2)
                            @if ($n === $list['page'])
                                <span aria-current="page"><span class="sr-only">Page </span>{{ $n }}</span>
                            @else
                                <a class="cat-pages__num" href="{{ $pageUrl($n) }}"><span class="sr-only">Page </span>{{ $n }}</a>
                            @endif
                        @elseif (abs($n - $list['page']) === 3)
                            <span class="cat-pages__gap cat-pages__num" aria-hidden="true">…</span>
                        @endif
                    @endforeach
                    @if ($list['page'] < $list['last_page'])
                        <a href="{{ $pageUrl($list['page'] + 1) }}" rel="next"><x-catalogue-icon name="right" /><span class="sr-only">Next page</span></a>
                    @endif
                </div>
            </nav>
        @endif
    @elseif ($all > 0)
        <div class="empty empty--row">
            <h2>No products match</h2>
            <p>Try fewer words, another category, or clear the filters to see all {{ $all }} {{ \Illuminate\Support\Str::plural('product', $all) }}.</p>
            <a class="btn btn--secondary" href="{{ route('sites.products', $site->id) }}">Clear filters</a>
        </div>
    @else
        <div class="empty empty--row">
            <h2>Add your first product</h2>
            <p>Give it a name, a price in rupees and a few pictures. Add colours or sizes as options, each with its own stock. Keep it as a draft until it's ready.</p>
            <a class="btn" href="{{ route('sites.products.create', $site->id) }}" data-job-link="Add a product"><x-icon name="plus" />Add product</a>
        </div>
    @endif

    @if ($all === 0 || $published === 0)
        <p class="aside-note"><x-icon name="info" /><span>Until a product is published, the collection on your homepage reads “Catalogue coming soon” with your contact email.</span></p>
    @endif
@endsection
