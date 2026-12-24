{{-- Public booking pages: the business's own page, so no platform marketing around it. --}}
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
@hasSection('noindex')<meta name="robots" content="noindex, nofollow">@endif
</head>
<body class="bk">
<a class="skip-link" href="#main">Skip to content</a>
<main id="main" class="bk-main">
@yield('content')
</main>
<footer class="bk-foot"><span>Scheduling by <a href="{{ url('/') }}">{{ config('platform.name') }}</a></span></footer>
@include('partials.confirm-dialog')
</body>
</html>
