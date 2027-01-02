{{--
    Only for somebody who is in the team of another person: whose calendar, chats or stock is on the screen. Everybody has
    one account of their own, so nobody ever chooses among their own. The platform owner does not get it either.
--}}
@props(['accounts', 'current', 'action' => null, 'id' => 'account-switch'])
@php
    $me = (int) auth()->id();
    $mine = collect($accounts)->filter(fn ($a) => (int) $a->owner_id === $me);
    $own = $mine->firstWhere('id', $current->id) ?? $mine->firstWhere('account_user_id', $me) ?? $mine->first();
    $people = auth()->user()?->isSuperAdmin() ? collect() : collect($accounts)->filter(fn ($a) => (int) $a->owner_id !== $me || $a->id === $own?->id);
@endphp
@if ($people->count() > 1)
<form method="GET" @if ($action) action="{{ $action }}" @endif class="cal-switch">
    <label class="sr-only" for="{{ $id }}">Whose account</label>
    <select class="select" id="{{ $id }}" name="workspace" data-autosubmit>
        @foreach ($people as $a)<option value="{{ $a->id }}" @selected($a->id === $current->id)>{{ (int) $a->owner_id === $me ? 'Your account' : $a->name }}</option>@endforeach
    </select>
    <noscript><button class="btn btn--secondary">Open</button></noscript>
</form>
@endif
