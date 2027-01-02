@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', $booking->title)
@section('content')
@php($start = $booking->starts_at->setTimezone($timezone))
@php($end = $booking->ends_at->setTimezone($timezone))
@php($started = $booking->starts_at->getTimestamp() <= now()->getTimestamp())
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id]) }}">Bookings</a><span aria-hidden="true">/</span><span>{{ $booking->uid }}</span></nav>
    <div><h1>{{ $booking->title }}</h1><p>{{ $start->format('l j F Y, H:i') }}–{{ $end->format('H:i') }} ({{ $timezone }}) · {{ $booking->minutes() }} min</p></div>
    @include('calendar.partials.status', ['status' => $booking->status])
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

<div class="cal-detail">
<section class="sheet cal-sheet">
    <h2>Details</h2>
    <dl class="cal-dl">
        <dt>Host</dt><dd>{{ $booking->host?->name ?? '—' }}</dd>
        <dt>Where</dt><dd>{{ \App\Models\Calendar\EventType::LOCATIONS[$booking->location] ?? $booking->location }}@if($booking->location_details && ! $booking->room_name)<br><span class="cal-wrap">@if (str_starts_with($booking->location_details, 'https://'))<a class="link" href="{{ $booking->location_details }}" target="_blank" rel="noopener noreferrer">{{ $booking->location_details }}</a>@else{{ $booking->location_details }}@endif</span>@endif
            @if ($booking->ends_at->isFuture() && \App\Services\Calendar\Video\GoogleMeet::waits($booking))<br><span class="hint">{{ app(\App\Services\Calendar\Video\GoogleMeet::class)->connected($booking->workspace_id, (int) $booking->host_id) ? 'Google is making the link. Open this page again in a minute.' : 'No link yet: the host has to connect a Google account under Business hours.' }}</span>@endif
            @if ($booking->room_name && $booking->host_join_key && $booking->status === 'confirmed' && ! $booking->room_closed_at && ($canHost ?? false))
                <br><a class="btn btn--secondary cal-join" href="{{ route('meet.show', $booking->host_join_key) }}" target="_blank" rel="noreferrer">Start the meeting</a>
            @elseif ($booking->room_name && $booking->room_closed_at)<br><span class="hint">Video room closed {{ $booking->room_closed_at->setTimezone($timezone)->format('j M, H:i') }}</span>@endif
        </dd>
        @if ($booking->room_name && $booking->host_joined_at)<dt>Host joined</dt><dd>{{ $booking->host_joined_at->setTimezone($timezone)->format('j M, H:i') }}</dd>@endif
        @if ($booking->buffer_before || $booking->buffer_after)<dt>Breaks</dt><dd>{{ $booking->buffer_before }} min before, {{ $booking->buffer_after }} min after</dd>@endif
        <dt>Booked through</dt><dd>{{ $booking->source === 'manual' ? 'Your team' : ucfirst(str_replace('_', ' ', $booking->source)) }}</dd>
        @if ($booking->reschedule_count)<dt>Moved</dt><dd>{{ $booking->reschedule_count }} {{ \Illuminate\Support\Str::plural('time', $booking->reschedule_count) }}</dd>@endif
        @if ($booking->cancel_reason)<dt>Reason</dt><dd>{{ $booking->cancel_reason }}</dd>@endif
    </dl>

    <h2>{{ $booking->eventType?->isGroup() ? 'People booked ('.$booking->attendees->where('status', 'confirmed')->count().' of '.$booking->eventType->seats.')' : 'Guest' }}</h2>
    <ul class="cal-people">
    @foreach ($booking->attendees as $a)
        <li @class(['is-off' => $a->status === 'cancelled'])>
            <span class="cal-wrap"><strong>@if ($a->contact_id && $canSeeContacts && app(\App\Services\ToolSwitches::class)->on('calendar.contacts'))<a class="link" href="{{ route('calendar.contacts.show', $a->contact_id) }}">{{ $a->name }}</a>@else{{ $a->name }}@endif</strong> <a href="mailto:{{ $a->email }}">{{ $a->email }}</a>@if($a->phone) · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $a->phone) }}">{{ $a->phone }}</a>@endif</span>
            @if ($a->status === 'cancelled')<span class="badge">Cancelled</span>@endif
            <span class="hint">Their time zone: {{ $a->timezone }}</span>
            @if ($booking->room_name)
                <span class="hint">@if ($a->removed_at)Removed from the video meeting @elseif ($a->joined_at)Joined {{ $a->joined_at->setTimezone($timezone)->format('H:i') }} · {{ (int) ceil($a->seconds_in_meeting / 60) }} min in the meeting @else Has not joined the video meeting @endif</span>
            @endif
            @foreach (($a->answers ?? []) as $q => $answer)<p class="cal-answer"><span class="hint">{{ \App\Services\Calendar\Questions::heading((string) $q) }}</span> {{ $answer }}</p>@endforeach
        </li>
    @endforeach
    </ul>
</section>

<aside class="sheet cal-sheet cal-actions">
    <h2>Actions</h2>
    @if ($booking->status === 'pending' && ! $started)
        <form method="POST" action="{{ route('calendar.bookings.approve', $booking->id) }}">@csrf<button class="btn btn--block">Approve</button></form>
        <form method="POST" action="{{ route('calendar.bookings.decline', $booking->id) }}" class="cal-form" data-confirm="The guest gets an email with your reason, and the time is free again. A payment is refunded in full." data-confirm-title="Decline this request?" data-confirm-danger data-confirm-ok-label="Decline">@csrf
            <label class="label" for="decline-reason">Reason <span class="opt">(sent to the guest)</span></label>
            <input class="input" id="decline-reason" name="reason" maxlength="500">
            <button class="btn btn--danger btn--block">Decline</button>
        </form>
    @elseif ($booking->status === 'pending')
        <p class="hint">This time has passed without an answer. The request ends by itself in a few minutes, and a payment is refunded.</p>
    @elseif ($booking->status === 'confirmed' && ! $started)
        @unless ($booking->eventType->isGroup())<a class="btn btn--secondary btn--block" href="{{ route('calendar.bookings.move', ['booking' => $booking->id]) }}" data-job-link>Move to another time</a>@endunless
        <form method="POST" action="{{ route('calendar.bookings.cancel', $booking->id) }}" class="cal-form" data-confirm="Everyone booked gets an email, and a payment is refunded in full. This can't be taken back." data-confirm-title="Cancel this meeting?" data-confirm-danger data-confirm-ok-label="Cancel meeting">@csrf
            <label class="label" for="cancel-reason">Reason <span class="opt">(sent to the guest)</span></label>
            <input class="input" id="cancel-reason" name="reason" maxlength="500">
            <button class="btn btn--danger btn--block">Cancel meeting</button>
        </form>
    @elseif (in_array($booking->status, ['confirmed', 'completed', 'no_show'], true) && $started)
        <p class="hint">{{ ['confirmed' => 'How did it go? Meetings you do not mark count as completed after a day.', 'completed' => 'Marked as completed. Not right?', 'no_show' => 'Marked as a no-show. Not right?'][$booking->status] }}</p>
        @if ($booking->status !== 'completed')<form method="POST" action="{{ route('calendar.bookings.outcome', $booking->id) }}">@csrf<input type="hidden" name="status" value="completed"><button @class(['btn btn--block', 'btn--secondary' => $booking->status !== 'confirmed'])>{{ $booking->status === 'confirmed' ? 'Mark as completed' : 'It took place' }}</button></form>@endif
        @if ($booking->status !== 'no_show')<form method="POST" action="{{ route('calendar.bookings.outcome', $booking->id) }}">@csrf<input type="hidden" name="status" value="no_show"><button class="btn btn--secondary btn--block">Guest did not show up</button></form>@endif
    @elseif ($booking->status === 'awaiting_payment')
        <p class="hint">The guest is paying. The time is held until the payment arrives or the hold runs out.</p>
        <form method="POST" action="{{ route('calendar.bookings.cancel', $booking->id) }}" data-confirm="The guest will not be able to finish paying, and others can book this time." data-confirm-title="Release this time?" data-confirm-danger data-confirm-ok-label="Release the time">@csrf<button class="btn btn--secondary btn--block">Release the time</button></form>
    @else
        <p class="hint">Nothing left to do for this meeting.</p>
    @endif

    @if ($otherHosts->isNotEmpty())
        <form method="POST" action="{{ route('calendar.bookings.reassign', $booking->id) }}" class="cal-form cal-handover" data-confirm="The time stays the same. The guest and both hosts get an email." data-confirm-title="Give this meeting to another host?" data-confirm-ok-label="Change host">@csrf
            <label class="label" for="re-host">Give to another host</label>
            <select class="select" id="re-host" name="host" required data-miss="Who takes it over?"><option value="">Choose…</option>@foreach ($otherHosts as $h)<option value="{{ $h->id }}">{{ $h->name }}</option>@endforeach</select>
            <button class="btn btn--secondary btn--block">Change host</button>
            <span class="hint">Same time. The guest and both hosts get an email.</span>
        </form>
    @endif

    @php($payments = $booking->payments()->get())
    @if ($payments->isNotEmpty())
        <h2>Payment</h2>
        <ul class="cal-history">
        @foreach ($payments as $p)
            <li><span>{{ $p->amount() }} · {{ \App\Models\Calendar\BookingPayment::LABELS[$p->status] ?? $p->status }}</span><time class="hint">{{ ($p->paid_at ?? $p->created_at)?->setTimezone($timezone)->format('j M, H:i') }}</time></li>
            @if ($p->status === 'refund_failed')
                <li class="hint">{{ $p->refund_error }}</li>
                <li><form method="POST" action="{{ route('calendar.payments.retry-refund', ['payment' => $p->id, 'workspace' => $booking->workspace_id]) }}">@csrf<button class="btn btn--secondary">Try the refund again</button></form></li>
            @endif
        @endforeach
        </ul>
        @if ($booking->status === 'confirmed' && ! $started)<p class="hint">Cancelling refunds the guest in full.</p>@endif
    @endif

    <h2>History</h2>
    <ol class="cal-history">
    @foreach ($booking->history->sortByDesc('id') as $h)
        <li><span>{{ $h->label() }}</span><time class="hint">{{ $h->created_at?->setTimezone($timezone)->format('j M, H:i') }}</time></li>
    @endforeach
    </ol>
</aside>
</div>
@endsection
