<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarSetup;
use App\Services\SiteConnections;
use App\Services\ToolSwitches;
use App\Support\ImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CalendarPageController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSetup $setup, private readonly SiteConnections $sites, private readonly ImageProcessor $images) {}

    private function managed(Request $r, ?string $workspaceId = null): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $workspaceId ?? $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only the owner and admins can change booking pages.');

        return $workspace;
    }

    public function index(Request $r): View
    {
        $workspace = $this->managed($r);
        $pages = BookingPage::query()->where('workspace_id', $workspace->id)->with(['eventTypes:id', 'schedule:id,name,timezone'])->orderBy('title')->get();

        // Chatbots this page can show. They need the AI tools, the calendar works without.
        $chatbots = app(ToolSwitches::class)->on('connections') && app(ToolSwitches::class)->on('ai.chatbot')
            ? DB::connection(config('tenancy.database.central_connection'))->table('ai_deployments')->where('workspace_id', $workspace->id)->orderBy('name')->get(['id', 'name', 'enabled', 'verified_at', 'assistant_id']) : collect();

        return view('calendar.pages', [
            'chatbots' => $chatbots,
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()),
            'pages' => $pages, 'sites' => $this->sites->sites($r->user()), 'shownOn' => app(ToolSwitches::class)->on('connections') ? $this->sites->sitesOfPages($pages->pluck('id')) : collect(),
            'schedules' => Schedule::query()->where('workspace_id', $workspace->id)->with('user:id,name')->orderByDesc('is_default')->orderBy('name')->get(),
            'types' => EventType::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->orderByDesc('is_active')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->managed($r);
        $page = $this->save($r, $workspace);

        return back()->with('status', 'Booking page created: '.\App\Services\Calendar\OwnAddress::link($page, 'book.page', $page->slug));
    }

    public function update(Request $r, BookingPage $page): RedirectResponse
    {
        $workspace = $this->managed($r, $page->workspace_id);
        $this->save($r, $workspace, $page);

        return back()->with('status', 'Booking page saved.');
    }

    public function destroy(Request $r, BookingPage $page): RedirectResponse
    {
        $this->managed($r, $page->workspace_id);
        $this->setup->deletePage($page);
        $page->logo_path && Storage::disk('public')->delete($page->logo_path);

        return back()->with('status', 'Booking page deleted. Meetings already booked stay in your calendar.');
    }

    /** The page and the sites it shows on are saved together, or not at all. */
    private function save(Request $r, object $workspace, ?BookingPage $page = null): BookingPage
    {
        $data = $this->validated($r, $page);
        $data['accent'] = $r->boolean('own_colour') ? strtolower((string) $data['accent']) : null;
        $old = $page?->logo_path;
        $new = $r->hasFile('logo') ? $this->images->store($r->file('logo'), 'calendar/'.$workspace->id.'/logos', 480, 240, true) : null;
        if ($r->hasFile('logo') && ! $new) {
            throw ValidationException::withMessages(['logo' => 'This picture could not be read. Try another PNG, JPG or WebP file.']);
        }
        if ($new || $r->boolean('remove_logo')) {
            $data['logo_path'] = $new;
        }
        try {
            $saved = $this->saveAll($r, $workspace, $data, $page);
        } catch (\Throwable $e) {
            $new && Storage::disk('public')->delete($new);
            throw $e;
        }
        if ($old && $old !== $saved->logo_path) {
            Storage::disk('public')->delete($old);
        }

        return $saved;
    }

    private function saveAll(Request $r, object $workspace, array $data, ?BookingPage $page): BookingPage
    {
        return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($r, $workspace, $data, $page) {
            $page = $this->setup->savePage($workspace, $data, $page);
            if (array_key_exists('sites_shown', $data)) {
                $this->sites->saveForPage($r->user(), $page, array_values(array_filter($data['sites'] ?? [])));
            }

            return $page;
        });
    }

    private function validated(Request $r, ?BookingPage $page): array
    {
        $r->merge(['slug' => strtolower(trim((string) $r->input('slug')))]);

        return $r->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', Rule::unique(BookingPage::class, 'slug')->ignore($page)],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'event_types' => ['nullable', 'array', 'max:50'],
            'event_types.*' => ['integer'],
            'schedule_id' => ['nullable', 'integer'],
            // Sent whenever the form lists sites, so that ticking none disconnects them all.
            'sites_shown' => ['nullable', 'boolean'],
            'sites' => ['nullable', 'array', 'max:200'],
            'sites.*' => ['uuid'],
            'chat_deployment_id' => ['nullable', 'uuid'],
            'own_colour' => ['nullable', 'boolean'],
            'accent' => ['nullable', 'required_if_accepted:own_colour', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            'remove_logo' => ['nullable', 'boolean'],
        ], ['logo.max' => 'The logo can be up to 2 MB.', 'accent.regex' => 'Choose the colour again.', 'slug.regex' => 'Use lower-case letters, numbers and dashes for the page address.', 'slug.unique' => 'This page address is taken. Try another.']);
    }
}
