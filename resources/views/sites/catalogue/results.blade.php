{{--
    A filtered product listing (design/pages/store-listing.html): filters (a sheet on phones and
    tablets, the sidebar from 990px), applied filters as chips, sort, the grid, "Load more" with a
    page list for browsers without script, the phone Filter | Sort bar and the sort sheet.
    $listing: App\Site\Catalogue\ProductListing::run(); $ctx; optional $tree (category group:
    ['up' => ?{label, url}, 'current' => ?{label, url}, 'items' => list<{label, url, current}>]),
    $emptyTitle, $emptyText, $otherCategories (list<{label, url}>), $noun ('product'|'piece').
--}}
@php
    use App\Site\Catalogue\ProductCard;
    use App\Support\Money;
    use Illuminate\Support\Str;

    $noun = $noun ?? 'product';
    $editorial = \App\Site\Sections\SectionView::tpl($ctx) === 'editorial';
    $products = $listing['products'];
    $total = (int) $listing['total'];
    $inUse = (int) $listing['filter_count'];
    $hasProducts = (int) $listing['unfiltered'] > 0;
    $tree = $tree ?? null;
    $sortId = 'cat-sort-select';
@endphp
<div class="cat-layout{{ $hasProducts ? ' cat-layout--side' : '' }}">
    @if ($hasProducts)
        <div class="cat-side" id="cat-filters" data-cat-sheet>
            <a class="cat-side__scrim" href="#" data-cat-close tabindex="-1" aria-hidden="true"></a>
            <section class="cat-side__panel" data-cat-panel aria-labelledby="cat-filters-title">
                <form class="cat-filters" method="get" action="{{ $listing['path'] }}" data-cat-filters data-filters>
                    @foreach ($listing['hidden']['filters'] as [$name, $value])<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <div class="cat-side__head"><h2 id="cat-filters-title">Filter</h2><a class="cat-x cat-side__close" href="#" data-cat-close data-cat-focus aria-label="Close filters">@include('sites.catalogue.glyph', ['name' => 'close'])</a></div>
                    <div class="cat-side__body">
                        @if ($tree && ($tree['items'] !== [] || $tree['up']))
                            <details class="cat-group" open>
                                <summary>Category</summary>
                                <ul class="cat-tree" role="list">
                                    @if ($tree['up'])<li><a class="cat-tree__up" href="{{ $tree['up']['url'] }}">@include('sites.catalogue.glyph', ['name' => 'left']){{ $tree['up']['label'] }}</a></li>@endif
                                    @if ($tree['current'])
                                        <li><a href="{{ $tree['current']['url'] }}" aria-current="page">{{ $tree['current']['label'] }}</a>
                                            @if ($tree['items'] !== [])
                                                <ul role="list">@foreach ($tree['items'] as $item)<li><a href="{{ $item['url'] }}">{{ $item['label'] }}</a></li>@endforeach</ul>
                                            @endif
                                        </li>
                                    @else
                                        @foreach ($tree['items'] as $item)<li><a href="{{ $item['url'] }}">{{ $item['label'] }}</a></li>@endforeach
                                    @endif
                                </ul>
                            </details>
                        @endif
                        @foreach ($listing['facets'] as $f => $facet)
                            <details class="cat-group" open>
                                <summary>{{ $facet['name'] }}@if ($facet['chosen'] > 0) <small>{{ $facet['chosen'] }} chosen</small>@endif</summary>
                                <fieldset><legend>{{ $facet['name'] }}</legend>
                                    @if ($facet['swatch'])
                                        <div class="cat-choices cat-choices--swatch">
                                            @foreach ($facet['values'] as $value)
                                                <label class="cat-check cat-check--swatch"><input type="checkbox" name="o[{{ $facet['name'] }}][]" value="{{ $value['label'] }}" @checked($value['checked'])><span class="cat-dot"@if ($value['swatch']) style="--sw:{{ $value['swatch'] }}"@endif aria-hidden="true"></span><span>{{ $value['label'] }}</span><span class="cat-n" aria-label="{{ $value['count'] }} {{ Str::plural($noun, $value['count']) }}">{{ $value['count'] }}</span></label>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="cat-pills">
                                            @foreach ($facet['values'] as $value)
                                                <label class="cat-pill"><input type="checkbox" name="o[{{ $facet['name'] }}][]" value="{{ $value['label'] }}" @checked($value['checked'])><span>{{ $value['label'] }} <small aria-label="{{ $value['count'] }} {{ Str::plural($noun, $value['count']) }}">{{ $value['count'] }}</small></span></label>
                                            @endforeach
                                        </div>
                                    @endif
                                </fieldset>
                            </details>
                        @endforeach
                        @if ($listing['price']['max'] > 0)
                            <details class="cat-group" open>
                                <summary>Price</summary>
                                <fieldset><legend>Price in rupees</legend>
                                    <div class="cat-range">
                                        <label>Min (₹)<input class="sf-input" type="number" name="min" min="0" step="1" inputmode="numeric" value="{{ $listing['price']['from'] }}" placeholder="{{ $listing['price']['min'] }}" aria-describedby="cat-price-hint"></label>
                                        <label>Max (₹)<input class="sf-input" type="number" name="max" min="0" step="1" inputmode="numeric" value="{{ $listing['price']['to'] }}" placeholder="{{ $listing['price']['max'] }}" aria-describedby="cat-price-hint"></label>
                                    </div>
                                    <p class="sf-hint" id="cat-price-hint">These {{ Str::plural($noun) }} cost {{ Money::format($listing['price']['min'] * 100) }} to {{ Money::format($listing['price']['max'] * 100) }}.</p>
                                </fieldset>
                            </details>
                        @endif
                        <div class="cat-instock"><label class="cat-check"><input type="checkbox" name="in_stock" value="1" @checked($listing['in_stock']['checked'])><span>In stock only</span><span class="cat-n" aria-label="{{ $listing['in_stock']['count'] }} {{ Str::plural($noun, $listing['in_stock']['count']) }}">{{ $listing['in_stock']['count'] }}</span></label></div>
                    </div>
                    <div class="cat-side__foot">@if ($inUse > 0)<a class="cat-clear" href="{{ $listing['clear_url'] }}">Clear all</a>@else<span></span>@endif<button class="sf-btn" type="submit">Show results</button></div>
                </form>
            </section>
        </div>
    @endif

    <section class="cat-results" aria-label="{{ Str::plural(Str::ucfirst($noun)) }}">
        @if ($hasProducts)
            <div class="cat-bar">
                @if ($listing['chips'] !== [])
                    <div class="cat-applied" role="group" aria-label="Filters in use">
                        @foreach ($listing['chips'] as $chip)
                            <a class="cat-chip cat-chip--on" href="{{ $chip['url'] }}">{{ $chip['label'] }} @include('sites.catalogue.glyph', ['name' => 'close'])<span class="sr-only">, remove this filter</span></a>
                        @endforeach
                        <a class="cat-clear" href="{{ $listing['clear_url'] }}">Clear all</a>
                    </div>
                @endif
                <div class="cat-tools">
                    <a class="cat-filter-btn" href="#cat-filters">@include('sites.catalogue.glyph', ['name' => 'filter'])Filter @if ($inUse > 0)<span class="badge" aria-label="{{ $inUse }} in use">{{ $inUse }}</span>@endif</a>
                    <form method="get" action="{{ $listing['path'] }}" data-cat-sort>
                        @foreach ($listing['hidden']['sort'] as [$name, $value])<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <label for="{{ $sortId }}">Sort by</label>
                        <select class="sf-select" id="{{ $sortId }}" name="sort" data-autosubmit>
                            @foreach ($listing['sorts'] as $key => $label)<option value="{{ $key }}" @selected($listing['sort'] === $key)>{{ $label }}</option>@endforeach
                        </select>
                        <noscript><button class="sf-btn sf-btn--ghost" type="submit">Sort</button></noscript>
                    </form>
                </div>
            </div>
        @endif

        @if ($products->isEmpty())
            <div class="sf-empty cat-empty">
                @if ($hasProducts)
                    <h2>Nothing matches these filters</h2>
                    <p>No {{ Str::plural($noun) }} here match everything you chose. Remove a filter to see more.</p>
                    <div class="cat-applied">
                        @foreach ($listing['chips'] as $chip)<a class="cat-chip cat-chip--on" href="{{ $chip['url'] }}">{{ $chip['label'] }} @include('sites.catalogue.glyph', ['name' => 'close'])<span class="sr-only">, remove this filter</span></a>@endforeach
                        <a class="cat-clear" href="{{ $listing['clear_url'] }}">Clear all</a>
                    </div>
                @else
                    <h2>{{ $emptyTitle ?? 'Nothing here yet' }}</h2>
                    <p>{{ $emptyText ?? 'New pieces are on their way.' }}</p>
                    @if (($otherCategories ?? []) !== [])
                        <ul class="cat-chips" role="list" aria-label="Other categories">@foreach ($otherCategories as $other)<li><a class="cat-chip" href="{{ $other['url'] }}">{{ $other['label'] }}</a></li>@endforeach</ul>
                    @endif
                @endif
            </div>
        @else
            <ul class="sf-grid" id="cat-grid" data-cat-grid role="list">
                @foreach ($products as $i => $product)
                    @include('sites.catalogue.card', ['card' => ProductCard::make($product, $ctx), 'eager' => $i === 0 && $listing['page'] === 1, 'excerpt' => $editorial])
                @endforeach
            </ul>
            <div class="cat-more" data-cat-more-wrap data-total="{{ $total }}">
                <p data-cat-shown>
                    @if ($listing['last_page'] === 1)
                        Showing {{ $total === 1 ? 'the only' : 'all '.$total }} {{ Str::plural($noun, $total) }}
                    @elseif ($listing['page'] === 1)
                        Showing {{ $listing['shown_to'] }} of {{ $total }} {{ Str::plural($noun, $total) }}
                    @else
                        Showing {{ $listing['shown_from'] }} to {{ $listing['shown_to'] }} of {{ $total }} {{ Str::plural($noun, $total) }}
                    @endif
                </p>
                @if ($listing['next_url'])<a class="sf-btn sf-btn--ghost" href="{{ $listing['next_url'] }}" data-cat-more>Load more</a>@endif
                @if ($listing['last_page'] > 1)
                    <nav aria-label="Pages"><ul class="cat-pages" role="list">
                        @if ($listing['prev_url'])<li><a href="{{ $listing['prev_url'] }}" rel="prev">Previous</a></li>@endif
                        @for ($p = max(1, $listing['page'] - 2); $p <= min($listing['last_page'], $listing['page'] + 2); $p++)
                            <li>@if ($p === $listing['page'])<span aria-current="page">{{ $p }}</span>@else<a href="{{ ($listing['page_url'])($p) }}">{{ $p }}</a>@endif</li>
                        @endfor
                        @if ($listing['next_url'])<li><a href="{{ $listing['next_url'] }}" rel="next">Next</a></li>@endif
                    </ul></nav>
                @endif
            </div>
        @endif
    </section>
</div>

@if ($hasProducts)
    <div class="cat-dock" role="region" aria-label="Filter and sort">
        <a href="#cat-filters">@include('sites.catalogue.glyph', ['name' => 'filter'])Filter @if ($inUse > 0)<span class="badge" aria-label="{{ $inUse }} in use">{{ $inUse }}</span>@endif</a>
        <a href="#cat-sort">@include('sites.catalogue.glyph', ['name' => 'sort'])Sort</a>
    </div>
    <div class="cat-sheet" id="cat-sort" data-cat-sheet>
        <a class="cat-sheet__scrim" href="#" data-cat-close tabindex="-1" aria-hidden="true"></a>
        <div class="cat-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="cat-sort-title" data-cat-panel>
            <form method="get" action="{{ $listing['path'] }}" data-cat-sort>
                @foreach ($listing['hidden']['sort'] as [$name, $value])<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <div class="cat-sheet__head"><h2 id="cat-sort-title">Sort by</h2><a class="cat-x" href="#" data-cat-close aria-label="Close sorting">@include('sites.catalogue.glyph', ['name' => 'close'])</a></div>
                <fieldset><legend>Sort by</legend>
                    @foreach ($listing['sorts'] as $key => $label)
                        <label><input type="radio" name="sort" value="{{ $key }}" @checked($listing['sort'] === $key) @if ($listing['sort'] === $key) data-cat-focus @endif data-autosubmit> {{ $label }}</label>
                    @endforeach
                </fieldset>
                <button class="sf-btn sf-btn--block cat-sheet__apply" type="submit">Sort</button>
            </form>
        </div>
    </div>
@endif
