<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@hasSection('title')@yield('title') · @endif{{ config('platform.name') }}</title>
@hasSection('description')<meta name="description" content="@yield('description')">@endif
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="manifest" href="{{ asset('studio.webmanifest') }}">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ config('platform.fonts_url') }}" rel="stylesheet">
@vite(['resources/css/platform.css', 'resources/js/platform.js'])
@stack('head')
