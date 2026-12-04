{{--
    Video: a still cover with a play button. Nothing loads from YouTube or Vimeo until the visitor
    presses play; storefront.js then swaps the cover for the player (without script the cover
    links to the video on its own site). $data['video'] comes from SectionView::video().
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $video = $data['video'];
    $poster = $ctx->image($settings['poster']);
    $ratio = ['16x9' => '16 / 9', '4x3' => '4 / 3', '1x1' => '1 / 1'][$settings['ratio']] ?? '16 / 9';
    $title = $heading !== '' ? $heading : 'Video';
@endphp
<section class="sf-section sf-sec-video" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Video"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <div class="sf-video" style="aspect-ratio:{{ $ratio }}">
            @if ($ctx->editing)<div class="sf-video__cover">@else<a class="sf-video__cover" href="{{ $video['watch'] }}" target="_blank" rel="noopener" data-sf-video="{{ $video['embed'] }}" data-sf-video-title="{{ $title }}">@endif
                @if ($poster)
                    @include('sites.sections.partials.img', ['img' => $poster, 'alt' => '', 'sizes' => '(min-width: 1240px) 1160px, 100vw', 'field' => $ctx->edit('poster')])
                @else
                    <span class="sf-video__plain" aria-hidden="true"{!! $ctx->edit('poster') !!}></span>
                @endif
                <span class="sf-video__play"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.5v13l10.5-6.5z"/></svg><span>Play video<span class="sr-only">: {{ $title }}</span></span></span>
            @if ($ctx->editing)</div>@else</a>@endif
        </div>
        <p class="sf-video__note">Plays from {{ $video['label'] }} when you press play.</p>
    </div>
</section>
