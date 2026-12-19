<p>Hello {{ $booking->guest_name }},</p>
@if ($booking->status === 'approved')
    <p>Your booking request is confirmed.</p>
@else
    <p>Your booking request could not be confirmed.</p>
@endif
<p>Hotel: {{ $hotelName }} · {{ $booking->room->location->name }}<br>
Room: {{ $booking->room->name }}<br>
Check in: {{ $booking->check_in->format('d M Y') }}<br>
Check out: {{ $booking->check_out->format('d M Y') }}<br>
Reference: {{ $booking->code }}</p>
@if ($booking->status === 'approved')
    <p>Total stay price: ₹{{ number_format(($booking->total_minor ?? 0) / 100, 2) }}. Payment arrangements are handled by the hotel.</p>
@endif
<p>{{ $hotelName }}</p>
