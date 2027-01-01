{{-- Only for someone who also helps in another person's account. Everybody else has one account and never sees this. --}}
@props(['accounts', 'current', 'action' => null, 'id' => 'account-switch'])
@if (count($accounts) > 1)
@php($own = collect($accounts)->where('owner_id', auth()->id()))
<form method="GET" @if ($action) action="{{ $action }}" @endif class="cal-switch">
    <label class="sr-only" for="{{ $id }}">Account</label>
    <select class="select" id="{{ $id }}" name="workspace" data-autosubmit>
        @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($a->id === $current->id)>{{ $own->count() === 1 && $own->first()->id === $a->id ? 'Your account' : $a->name }}</option>@endforeach
    </select>
    <noscript><button class="btn btn--secondary">Switch</button></noscript>
</form>
@endif
