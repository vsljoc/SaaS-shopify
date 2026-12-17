{{-- Announcement bar above the header (site-wide): a message and up to two outlined buttons. Hidden by Announcement::data() when switched off or empty. --}}
@php($href = $ctx->href($settings['link']))
@php($buttons = $data['buttons'] ?? [])
<div class="sf-announce sf-sec-announcement{{ $buttons ? ' sf-announce--buttons' : '' }}" role="region" aria-label="Announcement">
    @if (filled($settings['text']))
        @if ($href)<a href="{{ $href }}"><span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span></a>@else<span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span>@endif
    @endif
    @foreach ($buttons as $button)
        <a class="sf-announce__btn" href="{{ $button['href'] }}"><span{!! $ctx->edit($button['field']) !!}>{{ $button['label'] }}</span></a>
    @endforeach
</div>
