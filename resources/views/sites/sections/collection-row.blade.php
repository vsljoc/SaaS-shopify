{{--
    One published collection as a row of products in the owner's order (a swipe row on phones, a
    grid from 990px) with a link to the whole collection.
    $data: collection {id, name, slug, description, …}, url, products.
--}}
@php
    use App\Site\Catalogue\ProductCard;
    use App\Site\Sections\SectionView as V;

    $editorial = V::tpl($ctx) === 'editorial';
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $own = trim((string) $settings['heading']);
    $heading = $own !== '' ? $own : $data['collection']['name'];
    $text = filled($settings['text']) ? (string) $settings['text'] : '';
    $row = $settings['layout'] === 'row';
@endphp
<section class="sf-section sf-sec-collection-row cat-colrow {{ V::background($settings['background']) }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap">
        <div class="sf-head">
            <div>
                <{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $own !== '' ? $ctx->edit('heading') : '' !!}>{{ $heading }}</{{ $tag }}>
                @if ($text !== '')<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
            </div>
            @if ($settings['show_link'])<a class="tpl-textlink" href="{{ $data['url'] }}">See the collection</a>@endif
        </div>
        <ul class="{{ $row ? 'cat-row' : 'sf-grid' }}" role="list">
            @foreach ($data['products'] as $product)
                @include('sites.catalogue.card', ['card' => ProductCard::make($product, $ctx), 'excerpt' => $editorial, 'sizes' => $row ? '(min-width: 990px) 25vw, 45vw' : null])
            @endforeach
        </ul>
    </div>
</section>
