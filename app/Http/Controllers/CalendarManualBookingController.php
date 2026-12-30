<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Contact;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\Questions;
use App\Services\Calendar\SlotCalendar;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Owners and admins book a meeting for someone who called, wrote or walked in. */
final class CalendarManualBookingController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly SlotCalendar $slots, private readonly BookingService $bookings) {}

    private function managed(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only workspace owners and admins can book for a guest.');

        return $workspace;
    }

    private function types(object $workspace): \Illuminate\Database\Eloquent\Collection
    {
        return EventType::query()->where(['workspace_id' => $workspace->id, 'is_active' => true])->orderBy('title')->get();
    }

    private function timezone(Request $r, object $workspace): string
    {
        return Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'is_default' => true])->value('timezone') ?? 'UTC';
    }

    public function create(Request $r): View
    {
        $workspace = $this->managed($r);
        $q = $r->validate(['type' => ['nullable', 'integer'], 'duration' => ['nullable', 'integer'], 'week' => ['nullable', 'integer', 'min:0', 'max:60'],
            'start' => ['nullable', 'date_format:Y-m-d\TH:i:s\Z'], 'contact' => ['nullable', 'integer']]);
        $types = $this->types($workspace);
        $type = $types->firstWhere('id', (int) ($q['type'] ?? 0)) ?? $types->first();
        $tz = $this->timezone($r, $workspace);
        $minutes = $type && in_array((int) ($q['duration'] ?? 0), array_map('intval', $type->durations), true) ? (int) $q['duration'] : $type?->defaultDuration();
        $calendar = $type ? $this->slots->week($type, $tz, $minutes, (int) ($q['week'] ?? 0), byHost: true) : null;
        $start = $q['start'] ?? null;
        $offered = $start && $calendar ? collect($calendar['days'])->flatten(1)->firstWhere('start', $start) : null;

        return view('calendar.new-booking', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'types' => $types, 'type' => $type, 'minutes' => $minutes,
            'timezone' => $tz, 'calendar' => $calendar, 'start' => $offered ? $start : null, 'startGone' => $start && ! $offered,
            'selected' => $offered ? CarbonImmutable::parse($start)->setTimezone($tz) : null, 'zones' => DateTimeZone::listIdentifiers(),
            'questions' => Questions::of($type), 'contact' => isset($q['contact']) ? Contact::query()->where('workspace_id', $workspace->id)->find($q['contact']) : null,
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->managed($r);
        $type = $this->types($workspace)->firstWhere('id', (int) $r->input('type'));
        abort_unless($type !== null, 404);
        $data = $r->validate(Questions::rules($type, false) + [
            'start' => ['required', 'date_format:Y-m-d\TH:i:s\Z'], 'duration' => ['required', 'integer'], 'request_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s]{6,32}$/'], 'notes' => ['nullable', 'string', 'max:2000'],
            'tz' => ['required', 'string', 'max:64', fn ($attr, $value, $fail) => Clock::isValidZone((string) $value) || $fail('Choose a valid time zone.')],
        ], ['phone.regex' => 'Enter a phone number using digits, spaces and + ( ) -.'], Questions::names($type));
        try {
            $attendee = $this->bookings->book($type, null, Clock::toTs($data['start']), (int) $data['duration'], [
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'timezone' => Clock::canonicalZone($data['tz']) ?? 'UTC', 'answers' => Questions::answers($type, $data['answers'] ?? [], $data['notes'] ?? null),
            ], $data['request_id'], $r->user());
        } catch (CalendarException $e) {
            return redirect()->route('calendar.bookings.create', ['workspace' => $workspace->id, 'type' => $type->id, 'duration' => $data['duration']])
                ->withInput($r->except(['start', 'request_id']))->withErrors(['start' => $e->getMessage()]);
        }

        return redirect()->route('calendar.bookings.show', ['booking' => $attendee->booking_id])->with('status', 'Booked. '.$attendee->name.' has been emailed the details.');
    }
}
