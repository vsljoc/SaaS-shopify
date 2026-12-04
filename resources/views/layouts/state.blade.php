{{--
    Error and status pages (403, 404, 419, 429, 500, 503).

    These render while something is failing, so nothing here may touch the session, the signed-in
    user, the database or a CSRF token (no partials.head, no @auth, no csrf_token()).
    On a site's own host the page stays neutral: no platform wordmark, links to that site's home.

    Child views set $onPlatform before extending, and fill: title, code, heading, content, actions.
--}}
@php($onPlatform = $onPlatform ?? in_array(request()->getHost(), (array) config('tenancy.central_domains'), true))
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>@yield('title'){{ $onPlatform ? ' · '.config('platform.name') : '' }}</title>
@if ($onPlatform)<link rel="icon" href="{{ global_asset('favicon.svg') }}" type="image/svg+xml">@endif
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ config('platform.fonts_url') }}" rel="stylesheet">
@vite(['resources/css/platform.css', 'resources/js/platform.js'])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<main @class(['state-page', 'state-page--site' => ! $onPlatform]) id="main">
    <div class="state-page__card">
        @if ($onPlatform)
            <a class="wordmark" href="{{ url('/') }}" aria-label="{{ config('platform.name') }} home">{{ config('platform.name') }}<i>.</i></a>
        @endif
        <div class="state-page__code" aria-hidden="true">@yield('code')</div>
        <h1>@yield('heading')</h1>
        @yield('content')
        <div class="form-actions">
            @yield('actions')
        </div>
    </div>
</main>
</body>
</html>
