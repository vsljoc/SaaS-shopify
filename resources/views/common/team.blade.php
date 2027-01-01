@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'team'])

@section('title', 'Team · '.$site->store_name)

@php
    // Design: design/pages/team.html (owner) and team--not-owner.html (any other member, served as 403).
    $isStore = $site->site_type === 'ecommerce';
    $roleLabel = ['owner' => 'Owner', 'admin' => 'Admin', 'staff' => 'Staff'];
    // From TenantPolicy: manage = owner or admin; invite and remove = owner only.
    $abilities = [
        ['See '.$site->store_name.' in their list of sites', true, true, true],
        ['Design and publish the homepage', true, true, false],
        [$isStore ? 'Add and edit products' : 'Add and edit projects', true, true, false],
        $isStore ? ['Orders and payment settings', true, true, false] : null,
        ['Invite and remove people', true, false, false],
    ];
    $day = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->local()->format('j M') : '—';
    $err = fn (string $field) => $errors->first($field);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Team</h1>
            <p>People who can work on {{ $site->store_name }}.@unless($locked) Only you, as the owner, can invite or remove people.@endunless</p>
        </div>
        @unless ($locked)<a class="btn" href="#invite">Invite someone</a>@endunless
    </div>

    @if ($locked)
        <section class="locked" aria-labelledby="locked-title">
            <svg class="icon locked__icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg>
            <div>
                <h2 id="locked-title">Only the owner can manage the team</h2>
                <p>
                    {{ $owner?->name ?? 'The owner' }} owns {{ $site->store_name }}. Ask them to invite or remove people.
                    @if ($role === 'admin')
                        As an admin you can still change the design{{ $isStore ? ', products, orders and payments' : ' and projects' }}.
                    @else
                        Staff accounts can see this site in their list of sites but cannot open or change it yet.
                    @endif
                </p>
                <div class="form-actions">
                    @if ($role === 'admin')
                        @if (app(\App\Services\ToolSwitches::class)->on($isStore ? 'orders' : 'projects'))<a class="btn btn--secondary" href="{{ $isStore ? route('admin.orders.index', $site->id) : route('sites.projects', $site->id) }}">{{ $isStore ? 'Go to orders' : 'Go to projects' }}</a>@else<a class="btn btn--secondary" href="{{ route('sites.index') }}">Back to your sites</a>@endif
                    @else
                        <a class="btn btn--secondary" href="{{ route('sites.index') }}">Back to your sites</a>
                    @endif
                    @if ($owner?->email)
                        <a class="btn btn--ghost" href="mailto:{{ $owner->email }}">Email {{ \Illuminate\Support\Str::before($owner->name ?? 'the owner', ' ') }}</a>
                    @endif
                </div>
            </div>
        </section>
        @include('common.partials.team-roles', ['abilities' => $abilities, 'class' => ' roles--narrow'])
    @else
        <div class="stack">
                <section class="panel" aria-labelledby="members-title">
                    <div class="panel__head"><h2 id="members-title">Members</h2><span class="count-line"><span class="num">{{ $members->count() }}</span> {{ \Illuminate\Support\Str::plural('person', $members->count()) }}</span></div>
                    @if ($members->count() > 1)<p class="hint panel__hint">People here can work on {{ $site->store_name }} only. Your calendar, chats and stock are shared by all your sites, so you choose for each person whether they may use those too.</p>@endif
                    <div class="panel__body">
                        <ul class="members" role="list">
                            @foreach ($members as $member)
                                @php($initials = collect(explode(' ', trim((string) $member->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?')
                                <li class="member">
                                    <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                                    <div class="member__who"><strong>{{ $member->name }}@if ((int) $member->id === (int) auth()->id()) <span class="muted">(you)</span>@endif</strong><span class="sub">{{ $member->email }}</span></div>
                                    <span class="member__role">{{ $roleLabel[$member->role] ?? ucfirst($member->role) }}</span>
                                    @if ($member->role !== 'owner')
                                        <form class="member__account" method="POST" action="{{ route('sites.team.account', [$site->id, $member->id]) }}">
                                            @csrf
                                            <label class="sub" for="account-{{ $member->id }}">Calendar, chats and stock<span class="sr-only"> for {{ $member->name }}</span></label>
                                            <select class="select select--sm" id="account-{{ $member->id }}" name="access" data-autosubmit>
                                                <option value="none" @selected($member->account === null)>No access</option>
                                                <option value="staff" @selected($member->account !== null && $member->account !== 'admin')>Own meetings, answers chats</option>
                                                <option value="admin" @selected($member->account === 'admin')>Everything</option>
                                            </select>
                                            <noscript><button class="btn btn--secondary btn--sm">Save</button></noscript>
                                        </form>
                                    @endif
                                    <div class="member__act">
                                        @if ($member->role === 'owner')
                                            <span class="member__fixed"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg>Can't be removed</span>
                                        @else
                                            <form method="POST" action="{{ route('sites.team.remove', [$site->id, $member->id]) }}"
                                                  data-confirm="{{ $member->name }} loses access to {{ $site->store_name }} straight away. You can invite them again later."
                                                  data-confirm-title="Remove team member?" data-confirm-ok-label="Remove" data-confirm-danger>
                                                @csrf
                                                <button class="btn btn--danger btn--sm" type="submit">Remove<span class="sr-only"> {{ $member->name }}</span></button>
                                            </form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>

                <section class="panel" aria-labelledby="pending-title">
                    <div class="panel__head"><h2 id="pending-title">Invitations waiting</h2><span class="count-line"><span class="num">{{ $pending->count() }}</span> open</span></div>
                    <div class="panel__body">
                        @if ($pending->isEmpty())
                            <p class="pending-empty">No open invitations. Invitations you send appear here until they are accepted or expire.</p>
                        @else
                            <ul class="members" role="list">
                                @foreach ($pending as $invite)
                                    <li class="member member--invite">
                                        <span class="avatar avatar--invite" aria-hidden="true"><x-icon name="mail" /></span>
                                        <div class="member__who"><strong>{{ $invite->email }}</strong><span class="sub">Sent {{ $day($invite->created_at) }}@if ($invite->inviter_name) by {{ $invite->inviter_name }}@endif · expires {{ $day($invite->expires_at) }}</span></div>
                                        <span class="member__role">{{ $roleLabel[$invite->role] ?? ucfirst($invite->role) }}</span>
                                        <div class="member__act">
                                            <form method="POST" action="{{ route('sites.invitations.revoke', [$site->id, $invite->id]) }}"
                                                  data-confirm="The invitation to {{ $invite->email }} stops working straight away. You can send a new one later."
                                                  data-confirm-title="Withdraw invitation?" data-confirm-ok-label="Withdraw" data-confirm-danger>
                                                @csrf
                                                <button class="btn btn--danger btn--sm" type="submit">Withdraw<span class="sr-only"> the invitation to {{ $invite->email }}</span></button>
                                            </form>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>

                @include('common.partials.team-roles', ['abilities' => $abilities, 'class' => ''])

                <form class="panel" id="invite" data-job="Invite someone" data-job-note="To work on {{ $site->store_name }}" data-then="They get an email with a link that works for 7 days|They sign in with this address and confirm it before they can join" method="POST" action="{{ route('sites.invitations.store', $site->id) }}" novalidate>
                    @csrf
                    <div class="panel__head" data-job-hide><h2>Invite someone</h2></div>
                    <div class="panel__body">
                        <x-needs :items="$room" />
                        <div data-step="Who">
                        <div class="field">
                            <label class="label" for="invite-email">Email address</label>
                            @if ($err('email'))<p class="error" id="invite-email-error">{{ $err('email') }}</p>@endif
                            <input class="input" type="email" id="invite-email" name="email" maxlength="255" required autocomplete="off" spellcheck="false" value="{{ old('email') }}" data-miss="Which address should the invitation go to?"
                                   data-taken="{{ $members->pluck('email')->values()->toJson() }}" data-taken-say="This person is on the team already"
                                   data-warn-if="{{ $pending->pluck('email')->map(fn ($e) => strtolower($e))->values()->toJson() }}" data-warn="An invitation to this address is waiting already. This sends a second one."
                                   aria-describedby="invite-email-hint{{ $err('email') ? ' invite-email-error' : '' }}" @if($err('email')) aria-invalid="true" @endif>
                            <p class="hint" id="invite-email-hint">They need to sign in with this address and confirm it before they can join.</p>
                        </div>
                        </div>
                        <div data-step="What they may do">
                        @php($role = old('role', 'staff'))
                        <fieldset class="field fieldset">
                            <legend class="label">Role</legend>
                            @if ($err('role'))<p class="error" id="invite-role-error">{{ $err('role') }}</p>@endif
                            <div class="choice-grid">
                                <label class="choice choice--radio"><input type="radio" name="role" value="admin" @checked($role === 'admin')><span class="choice__title">Admin</span><span class="choice__text">Design, {{ $isStore ? 'products, orders and payments' : 'projects' }}. Can't change the team.</span></label>
                                <label class="choice choice--radio"><input type="radio" name="role" value="staff" @checked($role === 'staff')><span class="choice__title">Staff</span><span class="choice__text">Sees {{ $site->store_name }} in their list of sites. Can't open or change it yet.</span></label>
                            </div>
                        </fieldset>
                        </div>
                        <div class="form-actions form-actions--end"><button class="btn" type="submit">Send invitation</button></div>
                        <p class="hint invite-note" data-job-hide>The link in the email works for 7 days.</p>
                    </div>
                </form>
        </div>
    @endif
@endsection
