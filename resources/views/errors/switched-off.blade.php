{{-- A tool the platform owner switched off (App\Http\Middleware\BlockSwitchedOffTools). Needs $label, $message, $public, $canManage. --}}
@extends('layouts.state')

@php($onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true))

@section('title', $public ? 'Not available' : $label.' is switched off')
@section('code', '')
@section('heading', $public ? 'Not available right now' : $label.' is switched off')

@section('content')
    <p>{{ $public ? $message : 'It is not available right now. Nothing was deleted: everything is back as it was when the tool is switched on again.' }}</p>
@endsection

@section('actions')
    @if ($canManage)
        <a class="btn" href="{{ route('platform.tools') }}">Open Sidebar &amp; tools</a>
        <a class="btn btn--secondary" href="{{ route('sites.index') }}">Go to your sites</a>
    @elseif (! $public)
        <a class="btn" href="{{ route('sites.index') }}">Go to your sites</a>
    @elseif (! $onPlatform)
        <a class="btn" href="{{ url('/') }}">Go to the home page</a>
    @endif
@endsection
