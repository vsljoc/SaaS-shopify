@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', $contact->name ?: $contact->email)
@section('content')
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.contacts.index', ['workspace' => $workspace->id]) }}">Contacts</a><span aria-hidden="true">/</span><span>{{ $contact->name ?: $contact->email }}</span></nav>
    <div><h1>{{ $contact->name ?: $contact->email }}</h1><p><a class="link" href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>@if ($contact->phone) · <a class="link" href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->phone) }}">{{ $contact->phone }}</a>@endif</p></div>
    <a class="btn" href="{{ route('calendar.bookings.create', ['workspace' => $workspace->id, 'contact' => $contact->id]) }}">Book a meeting</a>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<div class="cal-detail">
<section class="sheet cal-sheet">
    <h2>Meetings</h2>
    @if ($bookings->isEmpty())
        <p class="cal-empty">No meetings.</p>
    @else
        <ul class="cal-list">
        @foreach ($bookings as $b)
            @php($at = $b->starts_at->setTimezone($timezone))
            @php($left = $b->attendees->every(fn ($a) => $a->status === 'cancelled'))
            <li class="cal-row">
                <div class="cal-row__when"><strong>{{ $at->format('j M Y') }}</strong><span>{{ $at->format('H:i') }}</span></div>
                <div class="cal-row__what"><a class="cal-row__title" href="{{ route('calendar.bookings.show', ['booking' => $b->id]) }}">{{ $b->title }}</a><span class="hint">Host: {{ $b->host?->name ?? '—' }}</span></div>
                @include('calendar.partials.status', ['status' => $left ? 'cancelled' : $b->status])
            </li>
        @endforeach
        </ul>
        {{ $bookings->links() }}
    @endif
</section>
<aside class="sheet cal-sheet cal-actions">
    <h2>Details</h2>
    <form method="POST" action="{{ route('calendar.contacts.update', $contact->id) }}" class="cal-form">@csrf @method('PUT')
        <label class="label" for="ct-name">Name</label><input class="input" id="ct-name" name="name" value="{{ old('name', $contact->name) }}" required maxlength="120" data-miss="A contact needs a name">
        <label class="label" for="ct-phone">Phone</label><input class="input" type="tel" id="ct-phone" name="phone" value="{{ old('phone', $contact->phone) }}" maxlength="32">
        <label class="label" for="ct-notes">Private notes</label><textarea class="textarea" id="ct-notes" name="notes" rows="5" maxlength="5000">{{ old('notes', $contact->notes) }}</textarea>
        <span class="hint">Only owners and admins of this workspace see notes.</span>
        <button class="btn btn--block">Save</button>
    </form>
    <form method="POST" action="{{ route('calendar.contacts.destroy', $contact->id) }}" class="cal-form" data-confirm-title="Delete this contact?" data-confirm="Delete this contact and its notes? Meetings already booked keep the guest's details. This cannot be undone." data-confirm-danger data-confirm-ok-label="Delete contact">@csrf @method('DELETE')<button class="btn btn--danger btn--block">Delete contact</button></form>
</aside>
</div>
@endsection
