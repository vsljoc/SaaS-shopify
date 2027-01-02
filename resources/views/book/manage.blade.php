@extends('layouts.booking')
@section('title', 'Your booking')
@section('noindex', '1')
@section('content')
@php($cancelled = $booking->status === 'cancelled' || $attendee->status === 'cancelled')
@php($live = ! $cancelled && in_array($booking->status, \App\Models\Calendar\Booking::BLOCKING, true))
@php($upcoming = $live && $booking->isUpcoming())
@php($type = $booking->eventType)
<div class="bk-card">
    @if (session('just_booked'))
        <div class="bk-done" role="status">
            <x-icon name="check" />
            <h1>{{ $booking->status === 'pending' ? 'Request sent' : "You're booked" }}</h1>
            <p>{{ $booking->status === 'pending' ? 'The host will confirm soon. We have emailed you the details.' : 'A confirmation is on its way to '.$attendee->email.'.' }}</p>
        </div>
    @else
        <header class="bk-intro"><h1>Your booking</h1></header>
    @endif
    @if (session('status'))<div class="alert alert--ok" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

    @if ($booking->status === 'awaiting_payment' && $attendee->status === 'confirmed')
        <div class="bk-pay" role="status">
            @if ($payment && $payment->expires_at->isFuture())
                <h2>Finish paying to book this time</h2>
                <p>We are holding this time for you until {{ $payment->expires_at->setTimezone($tz)->format('H:i') }} ({{ $tz }}). Your booking is confirmed as soon as {{ \App\Services\Calendar\Payments\PaidBookings::PROVIDERS[$payment->provider] ?? 'the payment provider' }} tells us the payment arrived. This page updates on its own.</p>
                <form method="POST" action="{{ route('booking.pay', $key) }}">@csrf<button class="btn btn--action">Pay {{ $payment->amount() }}</button></form>
            @else
                <h2>Checking your payment</h2>
                <p>If you have paid, we are waiting for the confirmation. This page updates on its own. If you did not pay, the time is released shortly.</p>
            @endif
        </div>
    @elseif ($booking->status === 'expired')
        <div class="alert" role="status">This time was released because the payment did not arrive in time. If money was taken, it is refunded in full.</div>
    @endif

    <dl class="bk-summary">
        <dt>What</dt><dd>{{ $booking->title }}</dd>
        <dt>When</dt><dd>{{ $start->format('l j F Y') }}<br>{{ $start->format('H:i') }}–{{ $end->format('H:i') }} <span class="hint">({{ $tz }})</span></dd>
        <dt>With</dt><dd>{{ $booking->host?->name ?? '—' }}</dd>
        <dt>Where</dt><dd>{{ \App\Models\Calendar\EventType::LOCATIONS[$booking->location] ?? $booking->location }}
            @if ($booking->room_name && $attendee->join_key && $booking->status === 'confirmed' && $live && ! $attendee->removed_at)
                <br><a class="btn btn--action bk-join" href="{{ route('meet.show', $attendee->join_key) }}" rel="noreferrer">Join the meeting</a>
                <br><span class="hint">Opens {{ config('livekit.early_minutes') }} minutes before the start. Nothing to install.</span>
            @elseif ($booking->status === 'confirmed' && $live && $booking->location_details && ! $booking->room_name)<br><span class="cal-wrap">@if(str_starts_with($booking->location_details, 'https://'))<a class="link" href="{{ $booking->location_details }}" rel="noopener noreferrer" target="_blank">{{ $booking->location_details }}</a>@else{{ $booking->location_details }}@endif</span>
            @elseif ($live && \App\Services\Calendar\Video\GoogleMeet::waits($booking))<br><span class="hint">The link is being made. Open this page again in a few minutes.</span>
            @elseif ($booking->status === 'pending')<br><span class="hint">Shared once the host confirms.</span>@endif</dd>
        @if ($payment && in_array($payment->status, \App\Models\Calendar\BookingPayment::COLLECTED, true))
            <dt>Payment</dt><dd>{{ $payment->amount() }} · {{ \App\Models\Calendar\BookingPayment::LABELS[$payment->status] }}</dd>
        @endif
        <dt>Status</dt><dd>
            @if ($cancelled)<span class="badge badge--bad">{{ $booking->cancelled_by === 'host' && $booking->status === 'cancelled' ? 'Cancelled by the host' : 'Cancelled' }}</span>
            @else<span @class(['badge', 'badge--ok' => $booking->status === 'confirmed', 'badge--warn' => $booking->status === 'pending', 'badge--info' => $booking->status === 'completed'])>{{ $booking->status === 'pending' ? 'Waiting for the host' : \App\Models\Calendar\Booking::LABELS[$booking->status] }}</span>@endif
        </dd>
    </dl>

    @if ($upcoming)
        <div class="bk-manage">
            @if ($type?->isPaid() && $booking->status !== 'awaiting_payment')
                <p class="hint">{{ $type->refund_on_cancel ? 'If you cancel, your payment is refunded in full.' : 'Payments are not refunded when you cancel. The host may still refund you.' }}</p>
            @endif
            @if ($booking->status === 'confirmed' && $attendee->status === 'confirmed')
                <a class="btn btn--secondary" href="{{ route('booking.calendar', $key) }}" rel="noreferrer" download>Add to my calendar</a>
            @endif
            @if ($type && ! $type->isGroup() && $booking->status !== 'awaiting_payment' && $booking->reschedule_count < $type->max_reschedules)
                <a class="btn btn--secondary" href="{{ route('booking.reschedule', $key) }}">Move to another time</a>
            @endif
            <form method="POST" action="{{ route('booking.cancel', $key) }}" data-confirm-title="Cancel this booking?" data-confirm="The host will be told." data-confirm-danger data-confirm-ok-label="Cancel booking" data-confirm-cancel-label="Keep it">@csrf
                <details class="bk-cancel"><summary>Cancel booking</summary>
                    <label class="label" for="bk-reason">Reason <span class="opt">(optional, shared with the host)</span></label>
                    <textarea class="textarea" id="bk-reason" name="reason" rows="2" maxlength="500"></textarea>
                    <button class="btn btn--danger">Cancel booking</button>
                </details>
            </form>
        </div>
    @elseif ($cancelled && $booking->page && $booking->page->is_active)
        <p><a class="btn btn--secondary" href="{{ route('book.page', $booking->page->slug) }}">Book a new time</a></p>
    @endif
    @if ($fromSite ?? null)<p><a class="btn btn--ghost" href="{{ $fromSite['url'] }}" rel="noreferrer"><x-icon name="arrow-left" />Back to {{ $fromSite['name'] }}</a></p>@endif
    <p class="hint">Keep this link private: anyone with it can change your booking.</p>
</div>
@endsection
