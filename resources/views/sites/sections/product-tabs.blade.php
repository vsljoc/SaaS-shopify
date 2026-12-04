{{--
    Products by category: one tab per category, switched without leaving the page
    (resources/js/storefront-catalogue.js). Without script the tab list is hidden and every panel
    shows under its own heading.
    $data: tabs (list of {id, name, url, products}).
--}}
@php
    use App\Site\Catalogue\ProductCard;
    use App\Site\Sections\SectionView as V;

    $editorial = V::tpl($ctx) === 'editorial';
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $tabs = $data['tabs'];
    $sub = $tag === 'h1' ? 'h2' : 'h3';
@endphp
<section class="sf-section sf-sec-product-tabs {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Products by category"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <div class="cat-tabs" data-cat-tabs>
            @if (count($tabs) > 1)
                <div class="cat-tabs__list" role="tablist" aria-label="{{ $heading !== '' ? $heading : 'Categories' }}">
                    @foreach ($tabs as $t => $tab)
                        <button class="cat-tab" type="button" role="tab" id="{{ $id }}-tab-{{ $t }}" aria-controls="{{ $id }}-panel-{{ $t }}" aria-selected="{{ $t === 0 ? 'true' : 'false' }}" tabindex="{{ $t === 0 ? '0' : '-1' }}">{{ $tab['name'] }}</button>
                    @endforeach
                </div>
            @endif
            @foreach ($tabs as $t => $tab)
                <div class="cat-tabs__panel" id="{{ $id }}-panel-{{ $t }}"@if (count($tabs) > 1) role="tabpanel" aria-labelledby="{{ $id }}-tab-{{ $t }}" tabindex="0"@endif>
                    <div class="cat-tabs__panel-head"><{{ $sub }}>{{ $tab['name'] }}</{{ $sub }}></div>
                    <ul class="sf-grid" role="list">
                        @foreach ($tab['products'] as $product)
                            @include('sites.catalogue.card', ['card' => ProductCard::make($product, $ctx), 'excerpt' => $editorial])
                        @endforeach
                    </ul>
                    @if ($settings['show_link'])
                        <div class="cat-tabs__foot"><a class="tpl-textlink" href="{{ $tab['url'] }}">See all of {{ $tab['name'] }}</a></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</section>
