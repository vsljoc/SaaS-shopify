{{--
    Products: search and sort, product cards (grid, rows or first-larger) and the no-results state.
    $data: products, total (published, ignoring the search), search, sort, searchable, more
    (a link to the whole category or collection when there are more than shown).
--}}
@php
    use App\Site\Catalogue\ProductCard;
    use App\Site\Sections\SectionView as V;
    use Illuminate\Support\Str;

    $t = V::tpl($ctx);
    $editorial = $t === 'editorial';
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $products = $data['products'];
    $total = (int) $data['total'];
    $search = (string) $data['search'];
    $sort = (string) $data['sort'];
    $noun = $editorial ? 'piece' : 'product';
    $gridClass = ['grid' => '', 'horizontal' => 'sf-grid--horizontal', 'featured' => 'sf-grid--featured'][$settings['layout']] ?? '';
    $cue = V::cue($settings['card_icon']);
    $fit = $settings['fit'] === 'contain' ? 'contain' : 'cover';
    $showToolbar = $data['searchable'] && ! $ctx->demo;
    $found = $products->count();
@endphp
<section class="sf-section sf-sec-featured-products {{ V::background($settings['background'], $editorial ? '' : 'surface') }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Products"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']) || $showToolbar || $editorial)
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                    @if ($search !== '')
                        <p class="tpl-count" role="status">{{ $found === 0 ? 'No' : $found }} {{ Str::plural($noun, $found === 1 ? 1 : 2) }} {{ $found === 1 ? 'matches' : 'match' }} “{{ $search }}”</p>
                    @elseif ($editorial)
                        <p class="tpl-count">{{ $total }} {{ Str::plural($noun, $total) }}</p>
                    @endif
                </div>
                @if ($showToolbar)
                    <form class="sf-toolbar" id="{{ $id }}-search" role="search" action="#{{ $id }}" method="get">
                        <label class="sf-search"><span class="sr-only">Search products</span><x-icon name="search" class="" /><input class="sf-input" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search the collection"></label>
                        <label><span class="sr-only">Sort by</span><select class="sf-select" name="sort" data-autosubmit>
                            <option value="newest" @selected($sort === 'newest')>Newest first</option>
                            <option value="price_low" @selected($sort === 'price_low')>Price, low to high</option>
                            <option value="price_high" @selected($sort === 'price_high')>Price, high to low</option>
                            <option value="name" @selected($sort === 'name')>Name, A to Z</option>
                        </select></label>
                    </form>
                @endif
            </div>
        @endif

        @if ($products->isEmpty())
            <div class="sf-empty">
                <h3>Nothing matches “{{ $search }}”</h3>
                <p>Search looks at product names and descriptions. Try a shorter word, or go back to all {{ $total }} {{ Str::plural($noun, $total) }}.</p>
                <a class="tpl-textlink" href="?#{{ $id }}">Clear the search</a>
            </div>
        @else
            <ul class="sf-grid {{ $gridClass }}" role="list">
                @foreach ($products as $product)
                    @include('sites.catalogue.card', ['card' => ProductCard::make($product, $ctx), 'excerpt' => $editorial, 'fit' => $fit, 'cue' => $cue])
                @endforeach
            </ul>
            @if (! empty($data['more']))
                <div class="cat-tabs__foot"><a class="tpl-textlink" href="{{ $data['more']['url'] }}">{{ $data['more']['label'] }}</a></div>
            @endif
        @endif
    </div>
</section>
