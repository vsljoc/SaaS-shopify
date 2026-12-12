{{-- Gallery: up to twelve pictures with captions, in an even grid or with the first one larger. --}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $ratio = $settings['ratio'] === 'auto' ? (['editorial' => 'portrait', 'business' => 'landscape', 'creative' => 'landscape'][$t] ?? 'square') : $settings['ratio'];
    $columns = max(2, min(4, (int) $settings['columns']));
    $count = count($blocks);
    $hasHeadLink = filled($settings['link_label'] ?? '') && $ctx->href($settings['link'] ?? null) !== null;
@endphp
<section class="sf-section sf-sec-gallery {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Gallery"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']) || $hasHeadLink)
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
                @include('sites.sections.partials.head-link')
            </div>
        @endif
        @if ($settings['layout'] === 'carousel')
            <div class="sf-carousel sf-carousel--center sf-carousel--gallery" data-sf-carousel>
                <ul class="sf-carousel__track" id="{{ $id }}-track" role="list" tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Gallery' }}">
                    @foreach ($blocks as $i => $block)
                        @php
                            $caption = trim((string) ($block['settings']['caption'] ?? ''));
                            $img = $ctx->image($block['settings']['image'] ?? null);
                        @endphp
                        <li class="sf-carousel__slide{{ $i === 0 ? ' is-active' : '' }}">
                            <figure>
                                <div class="sf-carousel__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => $caption, 'sizes' => '(min-width: 990px) 70vw, 88vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>
                                @if ($caption !== '')<figcaption class="sf-carousel__caption"{!! $ctx->edit('caption', $i) !!}>{{ $caption }}</figcaption>@endif
                            </figure>
                        </li>
                    @endforeach
                </ul>
                @include('sites.sections.partials.carousel-nav', ['track' => $id.'-track'])
            </div>
        @else
        <ul class="sf-gallery sf-gallery--{{ $settings['layout'] === 'mosaic' && $count >= 3 ? 'mosaic' : 'grid' }} sf-cols-{{ $columns }}" role="list">
            @foreach ($blocks as $i => $block)
                @php
                    $caption = trim((string) ($block['settings']['caption'] ?? ''));
                    $img = $ctx->image($block['settings']['image'] ?? null);
                @endphp
                <li>
                    <figure class="sf-gallery__item">
                        <div class="sf-gallery__media sf-ratio--{{ $ratio }}">
                            @include('sites.sections.partials.img', ['img' => $img, 'alt' => $caption, 'sizes' => '(min-width: 990px) '.(int) round(100 / $columns).'vw, 50vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])
                        </div>
                        @if ($caption !== '')<figcaption{!! $ctx->edit('caption', $i) !!}>{{ $caption }}</figcaption>@endif
                    </figure>
                </li>
            @endforeach
        </ul>
        @endif
    </div>
</section>
