<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\Contact;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\CalendarAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Everyone who ever booked with the workspace. Owners and admins only: it is the whole client list. */
final class CalendarContactController extends Controller
{
    public function __construct(private readonly CalendarAccess $access) {}

    private function managed(Request $r, ?string $workspaceId = null): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $workspaceId ?? $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only workspace owners and admins can see all contacts.');

        return $workspace;
    }

    private function search(object $workspace, string $text): Builder
    {
        $query = Contact::query()->where('workspace_id', $workspace->id);
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $query->whereRaw("(lower(coalesce(name, '')) like ? escape '\\' or email like ? escape '\\' or coalesce(phone, '') like ? escape '\\')", [$like, $like, $like]);
        }

        return $query;
    }

    public function index(Request $r): View
    {
        $workspace = $this->managed($r);
        $q = trim((string) ($r->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));

        return view('calendar.contacts', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'q' => $q, 'timezone' => $this->timezone($r, $workspace),
            'contacts' => $this->search($workspace, $q)->withCount('attendances')
                ->withMax('attendances as last_booked', 'created_at')->orderByDesc('last_booked')->orderBy('name')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Request $r, Contact $contact): View
    {
        $workspace = $this->managed($r, $contact->workspace_id);

        return view('calendar.contact', [
            'workspace' => $workspace, 'contact' => $contact, 'timezone' => $this->timezone($r, $workspace),
            'bookings' => Booking::query()->where('workspace_id', $workspace->id)->whereHas('attendees', fn ($a) => $a->where('contact_id', $contact->id))
                ->with(['host:id,name', 'attendees' => fn ($a) => $a->where('contact_id', $contact->id)])->orderByDesc('starts_at')->paginate(25),
        ]);
    }

    public function update(Request $r, Contact $contact): RedirectResponse
    {
        $this->managed($r, $contact->workspace_id);
        $contact->update($r->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s]{6,32}$/'], 'notes' => ['nullable', 'string', 'max:5000'],
        ], ['phone.regex' => 'Enter a phone number using digits, spaces and + ( ) -.']) + ['notes' => null, 'phone' => null]);

        return back()->with('status', 'Contact saved.');
    }

    public function destroy(Request $r, Contact $contact): RedirectResponse
    {
        $workspace = $this->managed($r, $contact->workspace_id);
        $contact->delete();

        return redirect()->route('calendar.contacts.index', ['workspace' => $workspace->id])->with('status', 'Contact deleted. Their meetings stay in your bookings.');
    }

    public function export(Request $r): StreamedResponse
    {
        $workspace = $this->managed($r);
        $q = trim((string) ($r->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));

        return response()->streamDownload(function () use ($workspace, $q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, ['Name', 'Email', 'Phone', 'Meetings', 'Notes'], ',', '"', '');
            // A cell that starts like a formula would run when the file is opened in a spreadsheet.
            $safe = fn (?string $v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;
            $this->search($workspace, $q)->withCount('attendances')->lazyById(500)->each(fn (Contact $c) => fputcsv($out, [$safe($c->name), $safe($c->email), $safe($c->phone), $c->attendances_count, $safe($c->notes)], ',', '"', ''));
            fclose($out);
        }, 'contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function timezone(Request $r, object $workspace): string
    {
        return Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'is_default' => true])->value('timezone') ?? 'UTC';
    }
}
