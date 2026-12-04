{{-- Announcement bar above the header (site-wide). Hidden by Announcement::data() when switched off. --}}
@php($href = $ctx->href($settings['link']))
<div class="sf-announce sf-sec-announcement" role="region" aria-label="Announcement">
    @if ($href)<a href="{{ $href }}"><span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span></a>@else<span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span>@endif
</div>
