{{--
    Review an invitation (invitations.show) and accept it by POST (invitations.accept).
    $review comes from WorkspaceInvitationService::review(): site details only when the invitation
    is still usable by the signed-in account; otherwise the unavailable state, which says nothing
    about the site. accept() still refuses anything unusable.
--}}
@extends('layouts.auth')

@php
    $user = auth()->user();
    $usable = $review['usable'] ?? false;
    $site = $usable ? $review['site'] : null;
    $isStore = $site && $site->site_type === 'ecommerce';
    $roleText = match ($review['role'] ?? null) {
        'admin' => $isStore
            ? 'Edit the design, products, orders and payment settings. Only the owner invites or removes people.'
            : 'Edit the design and projects. Only the owner invites or removes people.',
        'staff' => 'The site appears in your list. Changes stay with the owner and admins.',
        default => null,
    };
    $fromName = config('mail.from.name', config('platform.name'));
@endphp

@push('head')
<meta name="referrer" content="no-referrer">
@endpush

@section('title', $usable ? 'Join '.$site->store_name : 'Invitation unavailable')

@section('top')
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="auth-linkbtn" type="submit">Log out</button></form>
@endsection

@section('say', $usable ? 'One login works for every site you help run.' : 'Each invitation lasts seven days.')
@section('aside_label', 'The invitation email')
@section('aside')
    @include('auth.partials.mail-fragment', [
        'label' => 'The invitation email from '.$fromName.', with a Review invitation button',
        'subject' => $usable ? 'Invitation to '.$site->store_name : 'Invitation to a workspace',
        'to' => $usable ? $user->email : null,
        'lines' => ['You have been invited to join a workspace.'],
        'button' => 'Review invitation',
        'after' => ['The invitation expires in seven days. Sign in with this email address and verify it first.'],
    ])
@endsection

@section('content')
    @if ($usable)
        <h1>Join {{ $site->store_name }}</h1>
        <p>{{ $review['inviter'] ?: 'The owner' }} invited you to help run this {{ $isStore ? 'store' : 'website' }} on {{ config('platform.name') }}.</p>
        <div class="panel panel--flat auth-facts">
            <dl class="dl">
                <dt>Site</dt><dd><strong>{{ $site->store_name }}</strong><br>{{ $site->platform_host }}</dd>
                <dt>Your role</dt><dd><strong>{{ ucfirst($review['role']) }}</strong>@if ($roleText)<br>{{ $roleText }}@endif</dd>
                @if ($review['inviter'])<dt>Invited by</dt><dd>{{ $review['inviter'] }}</dd>@endif
                <dt>Expires</dt><dd><span class="num">{{ $review['expires_at']->format('j F Y') }}</span> <span class="muted">({{ $review['expires_at']->diffForHumans(['parts' => 1]) }})</span></dd>
                <dt>Signed in as</dt><dd>{{ $user->email }}</dd>
            </dl>
        </div>
        @error('invitation')<div class="alert alert--bad auth-flash" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
        <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}">
            @csrf
            <div class="form-actions">
                <button class="btn btn--action btn--lg" type="submit">Accept and join</button>
                <a class="btn btn--ghost btn--lg" href="{{ route('dashboard') }}">Not now</a>
            </div>
        </form>
        <p class="auth-note">{{ $site->store_name }} will appear in your sites next to any of your own. You keep one login for all of them.</p>
    @else
        <h1>This invitation can’t be used</h1>
        <p>It may have expired after seven days, been accepted already, or been sent to a different email address.</p>
        <div class="panel panel--flat auth-facts">
            <dl class="dl">
                <dt>Signed in as</dt><dd>{{ $user->email }}</dd>
                <dt>What to do</dt><dd>Ask the person who invited you to send a new invitation to the email you log in with.</dd>
            </dl>
        </div>
        <div class="form-actions">
            <a class="btn btn--lg" href="{{ route('sites.index') }}">Go to your sites</a>
        </div>
        <form class="auth-wrong" method="POST" action="{{ route('logout') }}">
            @csrf
            <span>Invited at another address?</span> <button class="auth-linkbtn" type="submit">Log out and switch account</button>
        </form>
    @endif
@endsection
