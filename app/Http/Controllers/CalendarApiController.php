<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\Insights;
use App\Services\Calendar\Questions;
use App\Services\Calendar\SlotCalendar;
use App\Services\Calendar\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Ramsey\Uuid\Uuid;

/**
 * Booking API v1 for a workspace key. It books with the same checks as the booking page: the server
 * picks the host and checks the time again; the client only chooses a type, a length and an offered time.
 */
final class CalendarApiController extends Controller
{
    public function __construct(private readonly BookingService $bookings, private readonly SlotCalendar $slots, private readonly Insights $insights) {}

    private function workspace(Request $r): object
    {
        return $r->attributes->get('cal_workspace');
    }

    private function type(Request $r, int $id): EventType
    {
        $type = EventType::query()->where(['workspace_id' => $this->workspace($r)->id, 'id' => $id])->first();
        abort_unless($type, 404, 'No such meeting type.');

        return $type;
    }

    private function booking(Request $r, string $uid): Booking
    {
        $booking = Booking::query()->with(['eventType', 'host', 'attendees'])->where(['workspace_id' => $this->workspace($r)->id, 'uid' => $uid])->first();
        abort_unless($booking, 404, 'No such booking.');

        return $booking;
    }

    private function eventType(EventType $t): array
    {
        return ['id' => $t->id, 'slug' => $t->slug, 'title' => $t->title, 'description' => $t->description, 'kind' => $t->kind,
            'durations' => array_map('intval', $t->durations), 'default_duration' => $t->defaultDuration(), 'location' => $t->location,
            'requires_approval' => (bool) $t->requires_approval, 'seats' => $t->isGroup() ? $t->seats : null, 'active' => (bool) $t->is_active, 'hidden' => (bool) $t->is_hidden,
            'questions' => Questions::of($t)];
    }

    public function eventTypes(Request $r): JsonResponse
    {
        $types = EventType::query()->where('workspace_id', $this->workspace($r)->id)->whereNull('archived_at')->orderBy('title')->get();

        return response()->json(['data' => $types->map(fn ($t) => $this->eventType($t))->values()]);
    }

    public function slots(Request $r, int $id): JsonResponse
    {
        $type = $this->type($r, $id);
        $q = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'min:1', 'max:14'], 'timezone' => ['nullable', 'string', 'max:64'], 'duration' => ['nullable', 'integer']]);
        $tz = Clock::canonicalZone($q['timezone'] ?? null) ?? $this->slots->hostTimezone($type);
        $minutes = (int) ($q['duration'] ?? $type->defaultDuration());
        if (! in_array($minutes, array_map('intval', $type->durations), true)) {
            return response()->json(['message' => 'Choose one of the meeting type\'s durations: '.implode(', ', $type->durations).'.'], 422);
        }
        if (! $type->is_active) {
            return response()->json(['data' => [], 'timezone' => $tz, 'duration' => $minutes]);
        }

        return response()->json(['data' => $this->slots->range($type, $tz, $minutes, $q['from'], (int) ($q['days'] ?? 7)), 'timezone' => $tz, 'duration' => $minutes]);
    }

    public function index(Request $r): JsonResponse
    {
        $q = $r->validate(['status' => ['nullable', Rule::in(array_keys(Booking::LABELS))],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = Booking::query()->with(['eventType', 'host', 'attendees'])->where('workspace_id', $this->workspace($r)->id)
            ->when($q['status'] ?? null, fn ($b, $s) => $b->where('status', $s))
            ->when($q['from'] ?? null, fn ($b, $v) => $b->where('starts_at', '>=', Carbon::createFromTimestampUTC(Clock::toTs($v))))
            ->when($q['to'] ?? null, fn ($b, $v) => $b->where('starts_at', '<', Carbon::createFromTimestampUTC(Clock::toTs($v))))
            ->orderBy('starts_at')->orderBy('id')->paginate((int) ($q['per_page'] ?? 50));

        return response()->json(['data' => collect($page->items())->map(fn ($b) => Webhooks::booking($b))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function show(Request $r, string $uid): JsonResponse
    {
        return response()->json(['data' => Webhooks::booking($this->booking($r, $uid))]);
    }

    public function store(Request $r): JsonResponse
    {
        $key = (string) $r->header('Idempotency-Key');
        if (! Uuid::isValid($key)) {
            return response()->json(['message' => 'Send an "Idempotency-Key" header with a new UUID for each booking. Repeat it to retry safely.'], 422);
        }
        $data = $r->validate([
            'event_type_id' => ['required', 'integer'], 'start' => ['required', 'date_format:Y-m-d\TH:i:s\Z'], 'duration' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'string', 'max:64'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $type = $this->type($r, (int) $data['event_type_id']);
        // Answers by question id. Missing required ones are accepted: a client may not know a new question yet.
        $answers = $r->validate(Questions::rules($type, false), [], Questions::names($type))['answers'] ?? [];
        $tz = Clock::canonicalZone($data['timezone']);
        if (! $tz) {
            return response()->json(['message' => 'Unknown time zone. Use an IANA name such as Asia/Kolkata.'], 422);
        }
        try {
            $attendee = $this->bookings->book($type, null, Clock::toTs($data['start']), (int) ($data['duration'] ?? $type->defaultDuration()), [
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'timezone' => $tz,
                'answers' => Questions::answers($type, $answers, $data['notes'] ?? null),
            ], // Keys from different workspaces can never meet.
                Uuid::uuid5(Uuid::NAMESPACE_URL, 'cal-api:'.$this->workspace($r)->id.':'.strtolower($key))->toString());
        } catch (CalendarException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status ?? 409);
        }
        $extra = ['manage_url' => \App\Services\Calendar\OwnAddress::link($attendee->booking->page, 'booking.manage', $attendee->manage_key)];
        if ($attendee->booking->status === Booking::AWAITING_PAYMENT) {
            // Send the guest to this page; the booking is confirmed by the provider, then booking.paid is sent.
            try {
                $extra['checkout_url'] = app(\App\Services\Calendar\Payments\PaidBookings::class)->checkoutUrl($attendee);
            } catch (CalendarException $e) {
                $extra['checkout_error'] = $e->getMessage();
            }
        }
        $booking = $this->booking($r, $attendee->booking->uid);

        return response()->json(['data' => Webhooks::booking($booking) + $extra], $attendee->wasRecentlyCreated ? 201 : 200);
    }

    public function cancel(Request $r, string $uid): JsonResponse
    {
        $booking = $this->booking($r, $uid);
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
        try {
            $this->bookings->cancelByHost($booking, $r->attributes->get('cal_actor'), $reason);
        } catch (CalendarException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status ?? 409);
        }

        return response()->json(['data' => Webhooks::booking($this->booking($r, $uid))]);
    }

    public function reschedule(Request $r, string $uid): JsonResponse
    {
        $booking = $this->booking($r, $uid);
        $start = $r->validate(['start' => ['required', 'date_format:Y-m-d\TH:i:s\Z']])['start'];
        try {
            $this->bookings->reschedule($booking, Clock::toTs($start), null, $r->attributes->get('cal_actor'));
        } catch (CalendarException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status ?? 409);
        }

        return response()->json(['data' => Webhooks::booking($this->booking($r, $uid))]);
    }

    public function analytics(Request $r): JsonResponse
    {
        $q = $r->validate(['period' => ['nullable', Rule::in(array_keys(Insights::PERIODS))], 'group' => ['nullable', Rule::in(array_keys(Insights::GROUPS))]]);
        $period = $q['period'] ?? '30';
        $group = $q['group'] ?? 'type';

        return response()->json(['data' => $this->insights->report($this->workspace($r)->id, $period, $group), 'period' => $period, 'group' => $group]);
    }
}
