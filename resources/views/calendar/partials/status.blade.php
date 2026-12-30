{{-- A booking's state as a badge. Needs $status. --}}
<span @class(['badge', 'badge--ok' => $status === 'confirmed', 'badge--warn' => in_array($status, ['pending', 'awaiting_payment'], true), 'badge--bad' => in_array($status, ['cancelled', 'no_show', 'expired'], true), 'badge--info' => $status === 'completed'])>{{ \App\Models\Calendar\Booking::LABELS[$status] ?? $status }}</span>
