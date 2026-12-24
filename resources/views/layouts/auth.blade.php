{{--
    Sign-in, sign-up, email check and invitation pages: a white sheet on sky, with one statement
    and a picture in the aside (hidden below 990px).

    Sections: title, top (right side of the top bar), content, say (the aside statement),
    aside (a fragment from resources/views/auth/partials), optional aside_label.
--}}
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="auth">
    <div class="auth__form">
        <header class="auth__top">
        @include('partials.ai-balance')
            <a class="wordmark" href="{{ url('/') }}" aria-label="{{ config('platform.name') }} home">{{ config('platform.name') }}<i>.</i></a>
            @yield('top')
        </header>
        <main class="auth__body" id="main">
            @yield('content')
        </main>
        <footer class="auth__foot"><p>© {{ now()->year }} {{ config('platform.name') }} · Stores and websites on your own address</p></footer>
    </div>
    <aside class="auth__aside" aria-label="@yield('aside_label', 'About '.config('platform.name'))">
        <p class="auth-say">@yield('say')</p>
        @yield('aside')
    </aside>
</div>
@stack('scripts')
</body>
</html>
