{{--
    Gallery: up to thirty pictures with captions.
      grid       an even grid (2-4 a row)            mosaic     the first picture larger
      justified  rows that fill the width, every picture keeping its shape (--r: width / height)
      strip      several side by side, scrolled with arrows ([data-sf-strip])
      carousel   one at a time in the middle ([data-sf-carousel])
    Full width drops the side margins. With the lightbox on, each picture is a link to its largest
    file that storefront.js ([data-sf-lightbox]) opens full screen with arrows, swipe, keys and the
    caption; without script the link opens the picture. With category buttons, storefront.js
    ([data-sf-gfilter]) shows one category at a time; without script every picture shows.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $layout = (string) ($settings['layout'] ?? 'grid');
    $ratio = $settings['ratio'] === 'auto' ? (['editorial' => 'portrait', 'business' => 'landscape', 'creative' => 'landscape'][$t] ?? 'square') : $settings['ratio'];
    $columns = max(2, min(6, (int) $settings['columns']));
    $gridColumns = min(4, $columns);
    $count = count($blocks);
    $hasHeadLink = filled($settings['link_label'] ?? '') && $ctx->href($settings['link'] ?? null) !== null;
    // In the editor a click selects the picture; the lightbox and filters are for visitors.
    $lightbox = ! empty($settings['lightbox']) && ! $ctx->editing;
    $full = ! empty($settings['full_width']);
    $items = [];
    $cats = [];
    foreach ($blocks as $i => $block) {
        $caption = trim((string) ($block['settings']['caption'] ?? ''));
        $category = trim((string) ($block['settings']['category'] ?? ''));
        $img = $ctx->image($block['settings']['image'] ?? null);
        $slug = $category !== '' ? Illuminate\Support\Str::slug($category) : '';
        if ($slug !== '') {
            $cats[$slug] = $category;
        }
        // The biggest file of the srcset, for the full-screen view.
        $big = $img['url'] ?? null;
        if ($img && ($img['srcset'] ?? '') !== '') {
            $widest = 0;
            foreach (explode(',', (string) $img['srcset']) as $candidate) {
                [$url, $w] = array_pad(preg_split('/\s+/', trim($candidate)), 2, '');
                if ((int) $w > $widest) { $widest = (int) $w; $big = $url; }
            }
        }
        $r = $img && ($img['height'] ?? 0) > 0 ? round((int) $img['width'] / (int) $img['height'], 3) : 1.5;
        $items[] = compact('i', 'caption', 'category', 'slug', 'img', 'big', 'r');
    }
    $filters = ! empty($settings['filters']) && count($cats) > 1;
    $allLabel = trim((string) ($settings['all_label'] ?? '')) ?: 'All';
    $sizes = $layout === 'strip' ? '(min-width: 990px) '.(int) round(100 / $columns).'vw, 70vw' : '(min-width: 990px) '.(int) round(100 / $gridColumns).'vw, 50vw';
@endphp
<section class="sf-section sf-sec-gallery{{ $full ? ' sf-gallery-full' : '' }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Gallery"@endif>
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
        @if ($filters)
            <div class="sf-gfilter" role="group" aria-label="Show pictures of" data-sf-gfilter="{{ $id }}-list" @if ($ctx->editing) data-sf-inert @endif>
                <button type="button" class="is-on" aria-pressed="true" data-cat=""{!! $ctx->edit('all_label') !!}>{{ $allLabel }}</button>
                @foreach ($cats as $slug => $label)<button type="button" aria-pressed="false" data-cat="{{ $slug }}">{{ $label }}</button>@endforeach
            </div>
        @endif
    @if ($full)</div>@endif
        @if ($layout === 'carousel')
            <div class="sf-carousel sf-carousel--center sf-carousel--gallery" data-sf-carousel>
                <ul class="sf-carousel__track" id="{{ $id }}-list" role="list" tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Gallery' }}" @if ($lightbox) data-sf-lightbox @endif>
                    @foreach ($items as $it)
                        <li class="sf-carousel__slide{{ $it['i'] === 0 ? ' is-active' : '' }}" @if ($it['slug'] !== '') data-cat="{{ $it['slug'] }}" @endif>
                            <figure>
                                <div class="sf-carousel__media">@include('sites.sections.partials.gallery-pic', ['it' => $it, 'sizes' => '(min-width: 990px) 70vw, 88vw'])</div>
                                @if ($it['caption'] !== '')<figcaption class="sf-carousel__caption"{!! $ctx->edit('caption', $it['i']) !!}>{{ $it['caption'] }}</figcaption>@endif
                            </figure>
                        </li>
                    @endforeach
                </ul>
                @include('sites.sections.partials.carousel-nav', ['track' => $id.'-list'])
            </div>
        @else
            @php
                $class = match (true) {
                    $layout === 'justified' => 'sf-gallery--justified',
                    $layout === 'strip' => 'sf-gallery--strip sf-strip__track',
                    $layout === 'mosaic' && $count >= 3 => 'sf-gallery--mosaic',
                    default => 'sf-gallery--grid',
                };
            @endphp
            @if ($layout === 'strip')<div class="sf-strip sf-gstrip" data-sf-strip style="--cols: {{ $columns }}">@endif
            <ul class="sf-gallery {{ $class }} sf-cols-{{ $gridColumns }}" id="{{ $id }}-list" role="list" @if ($layout === 'justified') style="--row: {{ max(160, min(420, (int) ($settings['row_height'] ?? 260))) }}px" @endif @if ($layout === 'strip') tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Gallery' }}" @endif @if ($lightbox) data-sf-lightbox @endif>
                @foreach ($items as $it)
                    <li @if ($it['slug'] !== '') data-cat="{{ $it['slug'] }}" @endif @if ($layout === 'justified') style="--r: {{ $it['r'] }}" @endif>
                        <figure class="sf-gallery__item">
                            <div class="sf-gallery__media{{ in_array($layout, ['justified'], true) ? '' : ' sf-ratio--'.$ratio }}">
                                @include('sites.sections.partials.gallery-pic', ['it' => $it, 'sizes' => $sizes])
                            </div>
                            @if ($it['caption'] !== '')<figcaption{!! $ctx->edit('caption', $it['i']) !!}>{{ $it['caption'] }}</figcaption>@endif
                        </figure>
                    </li>
                @endforeach
            </ul>
            @if ($layout === 'strip')@include('sites.sections.partials.carousel-nav', ['track' => $id.'-list'])</div>@endif
        @endif
    @unless ($full)</div>@endunless
</section>
