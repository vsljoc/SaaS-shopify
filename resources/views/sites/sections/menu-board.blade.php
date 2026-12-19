{{--
    Menu with prices: dishes under their part of the menu, the price at the end of a dotted line.
    $data: parts (name, dishes with their block index "i"), menus (slug => name, two or more), diets.
    storefront.js ([data-sf-menu]) shows one menu at a time; a dish without a menu always shows.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $heading = trim((string) $settings['heading']);
@endphp
<section class="sf-section sf-sec-menu-board sf-menuboard {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Menu"@endif>
    <div class="wrap">
        <div class="sf-menuboard__card{{ $settings['framed'] ? ' is-framed' : '' }}">
            @if ($heading !== '' || filled($settings['text']) || filled($settings['eyebrow']))
                <div class="sf-menuboard__head">
                    @if (filled($settings['eyebrow']))<p class="sf-menuboard__eyebrow"{!! $ctx->edit('eyebrow') !!}>{{ $settings['eyebrow'] }}</p>@endif
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            @endif
            @if ($data['menus'] !== [])
                <div class="sf-gfilter sf-menuboard__tabs" role="group" aria-label="Choose a menu" data-sf-menu="{{ $id }}-dishes">
                    <button type="button" class="is-on" aria-pressed="true" data-menu="">{{ trim((string) $settings['all_label']) ?: 'Everything' }}</button>
                    @foreach ($data['menus'] as $slug => $name)<button type="button" aria-pressed="false" data-menu="{{ $slug }}">{{ $name }}</button>@endforeach
                </div>
            @endif
            <div class="sf-menuboard__parts sf-menuboard__parts--{{ (int) $settings['columns'] }}" id="{{ $id }}-dishes">
                @foreach ($data['parts'] as $part)
                    <div class="sf-menuboard__part" data-menu-part>
                        @if ($part['name'] !== '')<{{ $sub }} class="sf-menuboard__title display">{{ $part['name'] }}</{{ $sub }}>@endif
                        <ul role="list">
                            @foreach ($part['dishes'] as $dish)
                                @php $img = $ctx->image($dish['image'] ?? null); @endphp
                                <li class="sf-dish{{ $img ? ' sf-dish--pic' : '' }}" data-menus="{{ implode(' ', $dish['menus']) }}">
                                    @if ($img)<div class="sf-dish__pic">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '72px', 'ph' => '', 'field' => $ctx->edit('image', $dish['i'])])</div>@endif
                                    <div class="sf-dish__line">
                                        <span class="sf-dish__name">@if ($dish['diet'])<i class="sf-diet sf-diet--{{ $dish['diet'] }}" role="img" aria-label="{{ $data['diets'][$dish['diet']] }}"></i>@endif<span{!! $ctx->edit('name', $dish['i']) !!}>{{ $dish['name'] }}</span>@if (filled($dish['label'] ?? '')) <em class="sf-dish__label"{!! $ctx->edit('label', $dish['i']) !!}>{{ $dish['label'] }}</em>@endif</span>
                                        @if (filled($dish['price'] ?? ''))<span class="sf-dish__dots" aria-hidden="true"></span><span class="sf-dish__price"{!! $ctx->edit('price', $dish['i']) !!}>{{ $dish['price'] }}</span>@endif
                                    </div>
                                    @if (filled($dish['text'] ?? ''))<p class="sf-dish__text"{!! $ctx->edit('text', $dish['i']) !!}>{{ $dish['text'] }}</p>@endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            @if (($settings['show_key'] && $data['diets'] !== []) || filled($settings['note']))
                <div class="sf-menuboard__foot">
                    @if ($settings['show_key'] && $data['diets'] !== [])
                        <ul class="sf-menuboard__key" role="list">@foreach ($data['diets'] as $diet => $name)<li><i class="sf-diet sf-diet--{{ $diet }}" aria-hidden="true"></i>{{ $name }}</li>@endforeach</ul>
                    @endif
                    @if (filled($settings['note']))<p class="sf-pre"{!! $ctx->edit('note') !!}>{{ $settings['note'] }}</p>@endif
                </div>
            @endif
        </div>
    </div>
</section>
