@php($seatOnly = $kind === 'cancelled' && $booking->isLive())
<p>Hello {{ $recipient === 'host' ? ($kind === 'unassigned' ? 'there' : ($booking->host->name ?? '')) : $attendee->name }},</p>
@if ($recipient === 'host')
    @switch($kind)
        @case('created')
            <p>@if ($booking->source === 'manual')<strong>{{ $booking->title }}</strong> with {{ $attendee->name ?? 'a guest' }} was booked for you.@else{{ $attendee->name ?? 'A guest' }} booked <strong>{{ $booking->title }}</strong>.@endif @if ($booking->status === 'pending') It is waiting for your approval.@endif</p>
            @break
        @case('cancelled')
            <p>@if ($seatOnly){{ $attendee->name ?? 'A guest' }} gave up their seat in <strong>{{ $booking->title }}</strong>. The session still takes place.@else<strong>{{ $booking->title }}</strong> was cancelled.@endif</p>
            @break
        @case('rescheduled')
            <p><strong>{{ $booking->title }}</strong> moved to a new time.</p>
            @break
        @case('reassigned')
            <p>You now host <strong>{{ $booking->title }}</strong> with {{ $attendee->name ?? 'a guest' }}.@if ($booking->status === 'pending') It is waiting for your approval.@endif</p>
            @break
        @case('unassigned')
            <p><strong>{{ $booking->title }}</strong> with {{ $attendee->name ?? 'a guest' }} is now hosted by {{ $booking->host->name ?? 'someone else' }}. You do not need to do anything.</p>
            @break
    @endswitch
@else
    @switch($kind)
        @case('created')
            <p>@if ($booking->status === 'pending')We received your request for <strong>{{ $booking->title }}</strong>. It is not confirmed yet; we will email you as soon as {{ $booking->host->name ?? 'the host' }} answers.@else Your meeting <strong>{{ $booking->title }}</strong> with {{ $booking->host->name ?? 'us' }} is booked.@endif</p>
            @break
        @case('approved')
            <p>Your meeting <strong>{{ $booking->title }}</strong> is confirmed.</p>
            @break
        @case('declined')
            <p>Your request for <strong>{{ $booking->title }}</strong> could not be confirmed.@if ($booking->cancel_reason) {{ $booking->cancel_reason }}@endif</p>
            @break
        @case('cancelled')
            <p>@if ($seatOnly)Your seat in <strong>{{ $booking->title }}</strong> is cancelled.@else<strong>{{ $booking->title }}</strong> is cancelled.@if ($booking->cancel_reason) {{ $booking->cancel_reason }}@endif @endif</p>
            @break
        @case('rescheduled')
            <p>Your meeting <strong>{{ $booking->title }}</strong> moved to a new time. Your links stay the same.</p>
            @break
        @case('reassigned')
            <p>{{ $booking->host->name ?? 'Someone else' }} now hosts your meeting <strong>{{ $booking->title }}</strong>. {{ $booking->location === 'google_meet' ? 'The time stays the same. The Google Meet link is new: please use the one below.' : 'The time and your links stay the same.' }}</p>
            @break
    @endswitch
@endif
<p><strong>{{ $start->format('l j F Y') }}, {{ $start->format('H:i') }}–{{ $end->format('H:i') }}</strong> ({{ $timezone }})<br>
{{ \App\Models\Calendar\EventType::LOCATIONS[$booking->location] ?? '' }}@if ($booking->location_details && $booking->location !== 'built_in_video' && ($recipient === 'host' || $booking->status === 'confirmed')): {{ $booking->location_details }}@endif</p>
@if (\App\Services\Calendar\Video\GoogleMeet::waits($booking))<p>{{ $recipient === 'host' ? 'This meeting has no Google Meet link yet. Check your Google account under Business hours.' : 'The Google Meet link follows. You find it on the page of your booking, behind the link below.' }}</p>@endif
@if ($joinUrl)
    <p><a href="{{ $joinUrl }}"><strong>{{ $recipient === 'host' ? 'Start the meeting' : 'Join the meeting' }}</strong></a><br>Opens {{ config('livekit.early_minutes') }} minutes before the start. {{ $recipient === 'host' ? 'This is your host link; do not share it.' : 'This link is just for you.' }}</p>
@endif
@if ($recipient === 'host' && $attendee && in_array($kind, ['created', 'reassigned'], true))
    <p>Email: {{ $attendee->email }}@if ($attendee->phone)<br>Phone: {{ $attendee->phone }}@endif @foreach (($attendee->answers ?? []) as $question => $answer)<br>{{ \App\Services\Calendar\Questions::heading((string) $question) }} {{ $answer }}@endforeach</p>
@endif
@if ($manageUrl && $booking->isLive())
    <p><a href="{{ $manageUrl }}">Move or cancel this booking</a></p>
@elseif ($recipient === 'attendee' && $bookAgainUrl && in_array($kind, ['cancelled', 'declined'], true))
    <p><a href="{{ $bookAgainUrl }}">Choose a new time</a></p>
@endif
@if ($adminUrl)
    <p><a href="{{ $adminUrl }}">Open the booking</a></p>
@endif
