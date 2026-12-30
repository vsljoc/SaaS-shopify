{{-- Public booking pages: the business's own page, so no platform marketing around it. --}}
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
@hasSection('noindex')<meta name="robots" content="noindex, nofollow">@endif
</head>
@php($bkPage = $page ?? ($booking ?? null)?->page)
@php($look = $bkPage instanceof \App\Models\Calendar\BookingPage ? $bkPage->look() : null)
<body class="bk" @if ($look) style="--bk-accent:{{ $look['accent'] }};--bk-on:{{ $look['on'] }};--bk-text:{{ $look['text'] }};--bk-soft:{{ $look['soft'] }}" @endif>
<a class="skip-link" href="#main">Skip to content</a>
<main id="main" class="bk-main">
@if ($bkPage instanceof \App\Models\Calendar\BookingPage && $bkPage->logoUrl())<p class="bk-logo"><img src="{{ $bkPage->logoUrl() }}" alt="{{ $bkPage->title }}"></p>@endif
@yield('content')
</main>
<footer class="bk-foot"><span>Scheduling by <a href="{{ url('/') }}">{{ config('platform.name') }}</a></span></footer>
@include('partials.confirm-dialog')
</body>
</html>
