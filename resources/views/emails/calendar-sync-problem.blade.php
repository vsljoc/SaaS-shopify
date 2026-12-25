<p>Hello {{ $connection->user->name ?? '' }},</p>
<p>We can no longer reach your {{ $connection->label() }}@if ($connection->account_email) ({{ $connection->account_email }})@endif. This usually happens after a password change or when access was removed.</p>
<p>Until you connect it again, new bookings are not added to it, and busy times added there since are not checked. The busy times we already know still block your booking pages.</p>
<p><a href="{{ $url }}"><strong>Connect it again</strong></a></p>
