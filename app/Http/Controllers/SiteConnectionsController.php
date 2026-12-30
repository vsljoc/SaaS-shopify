<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPage;
use App\Models\Tenant;
use App\Services\Ai\WidgetDeployments;
use App\Services\SiteConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** "Booking & chat" of one site: which booking pages and which chatbot its visitors see. */
final class SiteConnectionsController extends Controller
{
    public function __construct(private readonly SiteConnections $connections) {}

    private function site(string $tenantId): Tenant
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);

        return $site;
    }

    public function edit(Request $r, string $tenantId): View
    {
        $site = $this->site($tenantId);
        $links = $this->connections->linksOf($site);
        $mine = $this->connections->pages($r->user());
        // Pages a colleague connected from a workspace this person does not manage: they can only be taken off.
        $others = BookingPage::query()->whereIn('id', $links->pluck('booking_page_id')->diff($mine->pluck('id')))->orderBy('title')->get();

        return view('sites.connections', [
            'site' => $site, 'links' => $links->keyBy('booking_page_id'), 'pages' => $mine->concat($others),
            'button' => $links->firstWhere('show_button', true), 'any' => $links->first(),
            'chat' => $this->connections->chatOf($site),
            'assistants' => $this->connections->assistants($r->user()),
        ]);
    }

    public function update(Request $r, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $data = $r->validate([
            'pages' => ['nullable', 'array', 'max:20'], 'pages.*' => ['integer'],
            'button_page' => ['nullable', 'integer'],
            'button_label' => ['nullable', 'string', 'max:24'],
            'button_side' => ['required', 'in:'.implode(',', array_keys(SiteConnections::SIDES))],
        ]);
        $this->connections->saveForSite($r->user(), $site, $data['pages'] ?? [], isset($data['button_page']) ? (int) $data['button_page'] : null,
            (string) ($data['button_label'] ?? ''), $data['button_side']);

        return back()->with('status', 'Saved. Visitors see the change straight away.');
    }

    public function removeChat(string $tenantId, WidgetDeployments $deployments): RedirectResponse
    {
        $deployments->detach($this->site($tenantId));

        return back()->with('status', 'The chatbot is off this site and paused. Its settings and chats are kept.');
    }
}
