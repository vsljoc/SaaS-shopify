{{-- Store collection: search, sort, product cards, and the empty and no-results states. --}}
@php
    $pieces = fn (int $n): string => $n.' '.($isEditorial ? \Illuminate\Support\Str::plural('piece', $n) : \Illuminate\Support\Str::plural('product', $n));
    $gridClass = ['grid' => '', 'horizontal' => 'sf-grid--horizontal', 'featured' => 'sf-grid--featured'][$cardLayout];
@endphp
<section class="sf-section {{ $isEditorial ? '' : 'sf-section--surface' }}" id="shop" aria-labelledby="shop-title">
    <div class="wrap">
        <div class="sf-head">
            <div>
                <h2 class="sf-h2 display" id="shop-title">The collection</h2>
                @if ($search !== '' && $productTotal > 0)
                    @php $found = $products->count(); @endphp
                    <p class="tpl-count" role="status">{{ $found === 0 ? 'No' : $found }} {{ \Illuminate\Support\Str::plural($isEditorial ? 'piece' : 'product', $found === 1 ? 1 : 2) }} {{ $found === 1 ? 'matches' : 'match' }} “{{ $search }}”</p>
                @elseif ($isEditorial && $productTotal > 0)
                    <p class="tpl-count">{{ $pieces($productTotal) }}</p>
                @endif
            </div>
            @if ($productTotal > 0 && ! $templateDemo)
                <form class="sf-toolbar" id="shop-search" role="search" action="#shop" method="get">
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

        @if ($productTotal === 0)
            <div class="sf-empty">
                <h3>Catalogue coming soon</h3>
                <p>{{ $brand }} is preparing its collection.@if ($showContact) Write to {{ $email }} to hear when it is ready.@endif</p>
                @if ($showContact)<a class="sf-btn sf-btn--ghost" href="mailto:{{ $email }}">Email {{ $brand }}</a>@endif
                @if ($ownerView)
                    <p class="tpl-owner-hint">Only you see this note: shoppers see the message above until you publish a product.@isset($ownerAddUrl) <a href="{{ $ownerAddUrl }}">Add a product</a>@endisset</p>
                @endif
            </div>
        @elseif ($products->isEmpty())
            <div class="sf-empty">
                <h3>Nothing matches “{{ $search }}”</h3>
                <p>Search looks at product names and descriptions. Try a shorter word, or go back to all {{ $pieces($productTotal) }}.</p>
                <a class="tpl-textlink" href="{{ url('/') }}#shop">Clear the search</a>
            </div>
        @else
            <ul class="sf-grid {{ $gridClass }}" role="list">
                @foreach ($products as $product)
                    @php
                        $url = $productUrl($product);
                        $img = \App\Support\SiteContent::imageUrl($product);
                        $stock = \App\Support\Stock::state((int) $product->stock_quantity);
                    @endphp
                    <li><article class="sf-card">
                        <div class="sf-card__media" style="--fit:{{ $fit }}">
                            @if ($img)<img src="{{ $img }}" alt="{{ $product->name }}" width="800" height="800" loading="lazy">@else<span class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>@endif
                            @if ($stock !== 'in')<span class="sf-card__flag {{ $stock === 'out' ? 'sf-card__flag--out' : '' }}">{{ \App\Support\Stock::label((int) $product->stock_quantity) }}</span>@endif
                        </div>
                        <div class="sf-card__body">
                            <h3>@if ($url)<a href="{{ $url }}">{{ $product->name }}</a>@else{{ $product->name }}@endif</h3>
                            @if ($isEditorial && filled($product->description ?? null))<p class="tpl-excerpt">{{ \App\Support\SiteContent::excerpt($product->description, 120) }}</p>@endif
                            <p class="sf-card__price"><span>{{ \App\Support\Money::format($product->price_minor) }}</span>@if ($cue)<span class="sf-card__cue" aria-hidden="true">{{ $cue }}</span>@endif</p>
                        </div>
                    </article></li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
