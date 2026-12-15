{{--
    App banner: a rounded panel with a square picture (QR code or icon), the heading with its accent
    words, a line and the store buttons (partials.app-badges reads app_ios / app_android), and an
    optional picture on the right that rises in and floats (paused in the editor and for reduced motion).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    [$before, $mark, $after] = $data['parts'];
    $code = $ctx->image($settings['code'] ?? null);
    $pic = $ctx->image($settings['image'] ?? null);
    $panel = ($settings['background'] ?? '') !== '' ? V::background($settings['background']) : 'sf-appbanner__panel--tint';
@endphp
<section class="sf-section sf-sec-appbanner" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap">
        <div class="sf-appbanner {{ $panel }}{{ $pic ? ' sf-appbanner--pic' : '' }}{{ ($settings['float'] ?? true) ? ' sf-appbanner--float' : '' }}">
            @if ($code || $ctx->editing)
                <div class="sf-appbanner__code">@include('sites.sections.partials.img', ['img' => $code, 'alt' => 'Scan to get the app', 'sizes' => '160px', 'field' => $ctx->edit('code')])</div>
            @endif
            <div class="sf-appbanner__copy">
                <{{ $tag }} class="sf-appbanner__title display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $before }}@if ($mark !== '')<em>{{ $mark }}</em>@endif{{ $after }}</{{ $tag }}>
                @if (filled($settings['text'] ?? ''))<p class="sf-appbanner__text"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                @include('sites.sections.partials.app-badges', ['settings' => array_merge($settings, ['app_heading' => ''])])
            </div>
            @if ($pic || $ctx->editing)
                <div class="sf-appbanner__pic" aria-hidden="true">@include('sites.sections.partials.img', ['img' => $pic, 'alt' => '', 'sizes' => '(min-width: 990px) 280px, 40vw', 'field' => $ctx->edit('image')])</div>
            @endif
        </div>
    </div>
</section>
