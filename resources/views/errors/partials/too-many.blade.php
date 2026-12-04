{{-- Plain throttled page for limited actions other than log in (register, resend link, invitations). --}}
@extends('layouts.state')

@php
    $onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true);
    $referer = request()->headers->get('referer');
    $back = is_string($referer) && parse_url($referer, PHP_URL_HOST) === request()->getHost() ? $referer : url('/');
@endphp

@section('title', 'Too many attempts')
@section('code', '429')
@section('heading', 'Too many attempts')

@section('content')
    <p>This action has a limit to protect accounts. Wait {{ $wait ?? 'a minute' }}, then try again.</p>
@endsection

@section('actions')
    <a class="btn" href="{{ $back }}">Go back</a>
    @if ($onPlatform)
        <a class="btn btn--secondary" href="{{ url('/') }}">{{ config('platform.name') }} home</a>
    @endif
@endsection
