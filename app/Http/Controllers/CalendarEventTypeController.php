<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CalendarEventTypeRequest;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\Availability;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CalendarEventTypeController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSetup $setup, private readonly Availability $availability) {}

    private function managed(Request $r, ?string $workspaceId = null): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $workspaceId ?? $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only the owner and admins can change meeting types.');

        return $workspace;
    }

    public function index(Request $r): View
    {
        $workspace = $this->managed($r);
        $types = EventType::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->with('hosts:id,name')->orderByDesc('is_active')->orderBy('title')->get();
        // A type is shared through a page that lists it, so that its look and hours apply; any page opens a private one.
        $pages = BookingPage::query()->where('workspace_id', $workspace->id)->where('is_active', true)->orderBy('id')->with('eventTypes:id')->get();
        $firstPage = $pages->first();

        return view('calendar.event-types', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'types' => $types,
            'firstPage' => $firstPage,
            'pageOf' => $types->mapWithKeys(fn ($t) => [$t->id => $pages->first(fn ($p) => $p->eventTypes->contains('id', $t->id)) ?? $firstPage])->filter(),
            'warnings' => $types->where('is_active', true)->mapWithKeys(fn ($t) => [$t->id => $this->availability->hostsOf($t)['missing']])->filter(),
        ] + $this->formData($workspace, new EventType));
    }

    public function edit(Request $r, EventType $type): View
    {
        $workspace = $this->managed($r, $type->workspace_id);
        abort_if($type->archived_at !== null, 404);

        return view('calendar.event-type-edit', ['workspace' => $workspace, 'type' => $type->load('hosts:id,name'),
            'upcoming' => $type->bookings()->whereIn('status', Booking::BLOCKING)->where('ends_at', '>=', now())->count()] + $this->formData($workspace, $type));
    }

    public function store(CalendarEventTypeRequest $r): RedirectResponse
    {
        $workspace = $this->managed($r);
        $type = $this->setup->saveEventType($r->user(), $workspace, $r->validated());

        return redirect()->route('calendar.event-types.index', ['workspace' => $workspace->id])
            ->with('status', '"'.$type->title.'" is ready. Add it to a booking page to share it.');
    }

    public function update(CalendarEventTypeRequest $r, EventType $type): RedirectResponse
    {
        $workspace = $this->managed($r, $type->workspace_id);
        abort_if($type->archived_at !== null, 404);
        $this->setup->saveEventType($r->user(), $workspace, $r->validated(), $type);

        return redirect()->route('calendar.event-types.index', ['workspace' => $workspace->id])->with('status', 'Saved. Meetings already booked keep their original details.');
    }

    public function destroy(Request $r, EventType $type): RedirectResponse
    {
        $workspace = $this->managed($r, $type->workspace_id);
        abort_if($type->archived_at !== null, 404);
        $this->setup->deleteEventType($type);

        return redirect()->route('calendar.event-types.index', ['workspace' => $workspace->id])->with('status', '"'.$type->title.'" is deleted. Past meetings stay in your bookings.');
    }

    private function formData(object $workspace, EventType $type): array
    {
        $all = EventType::query()->where('workspace_id', $workspace->id)->get(['id', 'slug', 'is_active']);

        return [
            'limit' => $this->access->eventTypeLimit($workspace), 'active' => $all->where('is_active', true)->count(),
            'takenSlugs' => $all->where('id', '!=', $type->id)->pluck('slug')->values()->all(),
            'members' => $this->access->members($workspace),
            'videoAvailable' => app(\App\Services\Calendar\Video\VideoMeetings::class)->availableFor($workspace->id),
            'meetOn' => ($meet = app(\App\Services\Calendar\Video\GoogleMeet::class))->on(), 'meetMine' => $meet->connected($workspace->id, (int) auth()->id()),
            'paymentsReady' => app(\App\Services\Calendar\Payments\PaidBookings::class)->ready($workspace->id),
            'schedules' => Schedule::query()->where('workspace_id', $workspace->id)->with('user:id,name')->get(),
            'selectedHosts' => $type->exists ? $type->hosts->pluck('id')->all() : [],
            'weights' => $type->exists ? $type->hosts->mapWithKeys(fn ($h) => [$h->id => (int) $h->pivot->weight])->all() : [],
        ];
    }
}
