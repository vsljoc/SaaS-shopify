{{-- Logos: client, partner or press marks; a name without a logo is set in the display face. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
@endphp
<section class="sf-section sf-sec-logo-strip sf-logos-sec {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Logos"@endif>
    <div class="wrap">
        @if ($heading !== '')<{{ $tag }} class="sf-logos__title display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
        <ul class="sf-logos" role="list">
            @foreach ($blocks as $i => $block)
                @php
                    $name = trim((string) ($block['settings']['name'] ?? ''));
                    $img = $ctx->image($block['settings']['image'] ?? null);
                    $href = $ctx->href($block['settings']['link'] ?? null);
                @endphp
                @continue($name === '' && ! $img)
                <li>
                    @if ($href)<a class="sf-logo" href="{{ $href }}" rel="noopener"{!! $img ? '' : $ctx->edit('image', $i) !!}>@else<span class="sf-logo"{!! $img ? '' : $ctx->edit('image', $i) !!}>@endif
                    @if ($img)
                        <img src="{{ $img['url'] }}" alt="{{ $name }}" width="{{ $img['width'] ?? 240 }}" height="{{ $img['height'] ?? 80 }}" loading="lazy" decoding="async"{!! $ctx->edit('image', $i) !!}>
                    @else
                        <span class="sf-logo__name"{!! $ctx->edit('name', $i) !!}>{{ $name }}</span>
                    @endif
                    @if ($href)</a>@else</span>@endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
