{{--
    The plans and payment pages: a quiet page with one job. Much lighter than the tool around it: its own small stylesheet,
    the font does not hold up the page, and there is no menu and no alert to work out.
    Sections: title, back (where the link at the top leads), content.
--}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex">
<title>@yield('title') · {{ config('platform.name') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&amp;display=swap" media="print" onload="this.media='all'">
@vite('resources/css/checkout.css')
@stack('head')
</head>
<body class="pay">
<a class="skip-link" href="#main">Skip to content</a>
<header class="pay-top">
    <a class="wordmark" href="{{ route('dashboard') }}">{{ config('platform.name') }}<i>.</i></a>
    @yield('back')
</header>
<main class="pay-main" id="main">
    @yield('content')
</main>
</body>
</html>
