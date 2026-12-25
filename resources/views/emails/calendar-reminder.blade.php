<p>Hello {{ $attendee->name }},</p>
@if ($kind === 'thanks')
    <p>Thank you for meeting {{ $booking->host->name ?? 'us' }}. Do you have a question or feedback? Just reply to this email.</p>
    @if ($bookAgainUrl)
        <p><a href="{{ $bookAgainUrl }}">Book another time</a></p>
    @endif
@else
    <p>This is a reminder of <strong>{{ $booking->title }}</strong> with {{ $booking->host->name ?? 'us' }} {{ $when }}.</p>
    <p><strong>{{ $start->format('l j F Y') }}, {{ $start->format('H:i') }}–{{ $end->format('H:i') }}</strong> ({{ $timezone }})<br>
    {{ \App\Models\Calendar\EventType::LOCATIONS[$booking->location] ?? '' }}@if ($booking->location_details && $booking->location !== 'built_in_video'): {{ $booking->location_details }}@endif</p>
    @if ($joinUrl)
        <p><a href="{{ $joinUrl }}"><strong>Join the meeting</strong></a><br>Opens {{ config('livekit.early_minutes') }} minutes before the start. This link is just for you.</p>
    @endif
    @if ($manageUrl)
        <p>Can't make it? <a href="{{ $manageUrl }}">Move or cancel this booking</a></p>
    @endif
@endif
