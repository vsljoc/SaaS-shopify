{{--
    Announcement (site-wide): a message and up to two outlined buttons. Hidden by Announcement::data()
    when switched off or empty.
      top    a bar above the header
      float  a rounded note floating at the bottom of the screen, with a close button; storefront.js
             ([data-sf-note]) remembers the closing for this message (localStorage), so it stays
             closed on the next pages. Without script it simply stays.
--}}
@php($href = $ctx->href($settings['link']))
@php($buttons = $data['buttons'] ?? [])
@php($float = ($settings['position'] ?? 'top') === 'float')
<div class="sf-announce sf-sec-announcement{{ $buttons ? ' sf-announce--buttons' : '' }}{{ $float ? ' sf-announce--float' : '' }}" role="region" aria-label="Announcement" @if ($float) data-sf-note="{{ substr(md5((string) $settings['text'].implode('|', array_column($buttons, 'label'))), 0, 10) }}" @endif>
    @if ($float)<span class="sf-announce__dot" aria-hidden="true"></span>@endif
    @if (filled($settings['text']))
        @if ($href)<a href="{{ $href }}"><span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span></a>@else<span{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</span>@endif
    @endif
    @foreach ($buttons as $button)
        <a class="sf-announce__btn" href="{{ $button['href'] }}"><span{!! $ctx->edit($button['field']) !!}>{{ $button['label'] }}</span></a>
    @endforeach
    @if ($float)<button class="sf-announce__close" type="button" data-sf-note-close aria-label="Close this note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>@endif
</div>
