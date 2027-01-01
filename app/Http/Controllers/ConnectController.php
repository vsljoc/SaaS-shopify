<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPage;
use App\Services\Ai\WidgetDeployments;
use App\Services\SiteConnections;
use App\Services\ToolSwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Connect: every chatbot, booking page and site of a person, and which of them work together. */
final class ConnectController extends Controller
{
    public function __construct(private readonly SiteConnections $connections, private readonly WidgetDeployments $chatbots, private readonly ToolSwitches $tools) {}

    public function index(Request $r): View
    {
        $user = $r->user();
        $pages = $this->tools->on('calendar') ? $this->connections->pages($user) : collect();
        $assistants = $this->tools->on('ai.chatbot') ? $this->connections->assistants($user) : collect();

        return view('connect.index', [
            'sites' => $this->connections->sites($user),
            'pages' => $pages,
            'on' => $this->connections->sitesOfPages($pages->pluck('id')),
            'assistants' => $assistants->keyBy('id'),
            'chatbots' => DB::connection(config('tenancy.database.central_connection'))->table('ai_deployments')
                ->whereIn('assistant_id', $assistants->pluck('id'))->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'assistant_id', 'workspace_id', 'tenant_id', 'origin', 'enabled', 'verified_at', 'booking_page_id', 'booking_event_type_id']),
        ]);
    }

    public function chatbot(Request $r, string $deployment): RedirectResponse
    {
        abort_unless($this->tools->on('ai.chatbot'), 404);
        $data = $r->validate(['site' => ['nullable', 'uuid'], 'pages' => ['nullable', 'array', 'max:50'], 'pages.*' => ['integer'], 'booking' => ['nullable', 'string', 'max:40']]);
        $this->chatbots->connect($r->user(), $deployment, $data['site'] ?? null, array_map('intval', $data['pages'] ?? []), $data['booking'] ?? null);

        return redirect()->to(route('connect.index').'#chatbot-'.$deployment)->with('status', 'Saved. Visitors see the change straight away.');
    }

    public function page(Request $r, int $page): RedirectResponse
    {
        abort_unless($this->tools->on('calendar'), 404);
        $data = $r->validate(['sites' => ['nullable', 'array', 'max:50'], 'sites.*' => ['uuid']]);
        $found = $this->connections->pages($r->user())->firstWhere('id', $page);
        abort_unless($found instanceof BookingPage, 404);
        $this->connections->saveForPage($r->user(), $found, $data['sites'] ?? []);

        return redirect()->to(route('connect.index').'#page-'.$page)->with('status', 'Saved. Visitors see the change straight away.');
    }
}
