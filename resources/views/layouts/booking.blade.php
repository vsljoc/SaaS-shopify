{{-- Public booking pages: the business's own page, so no platform marketing around it. --}}
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
@php($embed = $embed ?? false)
@if ($embed || trim($__env->yieldContent('noindex')) !== '')<meta name="robots" content="noindex, nofollow">@endif
</head>
@php($bkPage = $page ?? ($booking ?? null)?->page)
@php($look = $bkPage instanceof \App\Models\Calendar\BookingPage ? $bkPage->look() : null)
<body @class(['bk', 'bk--embed' => $embed]) @if ($embed) data-bk-embed @endif @if ($look) style="--bk-accent:{{ $look['accent'] }};--bk-on:{{ $look['on'] }};--bk-text:{{ $look['text'] }};--bk-soft:{{ $look['soft'] }}" @endif>
<a class="skip-link" href="#main">Skip to content</a>
<main id="main" class="bk-main">
@if ($bkPage instanceof \App\Models\Calendar\BookingPage && $bkPage->logoUrl())<p class="bk-logo"><img src="{{ $bkPage->logoUrl() }}" alt="{{ $bkPage->title }}"></p>@endif
@yield('content')
</main>
@unless ($embed)
<footer class="bk-foot"><span>Scheduling by <a href="{{ config('app.url') }}">{{ config('platform.name') }}</a></span></footer>
@include('partials.confirm-dialog')
@if ($chat ?? null)<script async src="{{ $chat['src'] }}" data-chatbot="{{ $chat['id'] }}" data-position="{{ $chat['side'] }}"></script>@endif
@endunless
</body>
</html>
