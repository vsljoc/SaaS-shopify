<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CalendarPageController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSetup $setup) {}

    private function managed(Request $r, ?string $workspaceId = null): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $workspaceId ?? $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only workspace owners and admins can change booking pages.');

        return $workspace;
    }

    public function index(Request $r): View
    {
        $workspace = $this->managed($r);

        return view('calendar.pages', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()),
            'pages' => BookingPage::query()->where('workspace_id', $workspace->id)->with('eventTypes:id')->orderBy('title')->get(),
            'types' => EventType::query()->where('workspace_id', $workspace->id)->orderByDesc('is_active')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->managed($r);
        $page = $this->setup->savePage($workspace, $this->validated($r));

        return back()->with('status', 'Booking page created: '.route('book.page', $page->slug));
    }

    public function update(Request $r, BookingPage $page): RedirectResponse
    {
        $workspace = $this->managed($r, $page->workspace_id);
        $this->setup->savePage($workspace, $this->validated($r), $page);

        return back()->with('status', 'Booking page saved.');
    }

    private function validated(Request $r): array
    {
        $r->merge(['slug' => strtolower(trim((string) $r->input('slug')))]);

        return $r->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'event_types' => ['nullable', 'array', 'max:50'],
            'event_types.*' => ['integer'],
        ], ['slug.regex' => 'Use lower-case letters, numbers and dashes for the page address.']);
    }
}
