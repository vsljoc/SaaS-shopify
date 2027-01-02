{{--
    Create an account (AuthRequest register rules). The password rules are listed before submit and
    tick as they are met (platform.js [data-pw-rules]). On success the controller sends people to
    verification.notice.
--}}
@extends('layouts.auth')

@section('title', 'Create an account')

@section('top')
    <p class="auth__switch"><span>Have an account?</span> <a href="{{ route('login') }}">Log in</a></p>
@endsection

@section('say', 'An account first, then your own address.')
@section('aside_label', 'About '.config('platform.name'))
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'editor', 'more' => 'Pick a template, change the words, colours and pictures, and publish when it looks right.'])
@endsection

@section('content')
    <h1>Create your account</h1>
    <p>It takes two minutes. Next you confirm your email, then name your first site.</p>
    @include('auth.partials.google', ['new' => true])
    <form method="POST" action="{{ route('auth.register') }}">
        @include('auth.partials.register-fields')
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Create account</button></div>
    </form>
@endsection
