{{-- Forbidden: the account or its role on a site does not allow this (see TenantPolicy, provision-tenant). --}}
@extends('layouts.state')

@php($onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true))

@section('title', 'No access')
@section('code', '403')
@section('heading', $onPlatform ? 'You don’t have access to this' : 'You can’t open this page')

@section('content')
    @if ($onPlatform)
        <p>Your account or your role on this site doesn’t allow it. Creating a site needs a confirmed email, and only a site’s owner can invite people.</p>
    @else
        <p>This page is not available to your account.</p>
    @endif
@endsection

@section('actions')
    @if ($onPlatform)
        <a class="btn" href="{{ route('sites.index') }}">Go to your sites</a>
        <a class="btn btn--secondary" href="{{ route('verification.notice') }}">Confirm your email</a>
    @else
        <a class="btn" href="{{ url('/') }}">Go to the home page</a>
    @endif
@endsection
