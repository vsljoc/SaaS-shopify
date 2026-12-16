<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Tenant\SiteLead;
use App\Services\SiteLeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The owner's Leads inbox for one site (design/notes/LEADS.md). */
class SiteLeadController extends Controller
{
    public function __construct(private readonly SiteLeadService $leads) {}

    public function index(Request $request, string $tenantId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        [$status, $kind, $search] = $this->filters($request);
        $overview = $this->leads->overview($request->user(), $tenant, $status, $kind, $search);

        return view('admin.leads.index', [
            'tenant' => $tenant, 'status' => $status, 'kind' => $kind, 'search' => $search,
        ] + $overview);
    }

    public function show(Request $request, string $tenantId, int $leadId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $lead = $this->leads->find($request->user(), $tenant, $leadId);

        return view('admin.leads.show', ['tenant' => $tenant, 'lead' => $lead, 'newCount' => $this->leads->newCount($tenant)]);
    }

    public function status(Request $request, string $tenantId, int $leadId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', SiteLead::STATUSES)]]);
        $this->leads->setStatus($request->user(), $tenant, $leadId, $data['status']);
        $said = ['new' => 'Marked as new.', 'read' => 'Moved back to the inbox.', 'archived' => 'Archived.'][$data['status']];

        // Opening a message marks it read, so "new" and "archived" go back to the list.
        return $data['status'] !== 'read'
            ? redirect()->route('sites.leads', $tenant->id)->with('status', $said)
            : redirect()->route('sites.leads.show', [$tenant->id, $leadId])->with('status', $said);
    }

    public function destroy(Request $request, string $tenantId, int $leadId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $this->leads->delete($request->user(), $tenant, $leadId);

        return redirect()->route('sites.leads', $tenant->id)->with('status', 'Message deleted.');
    }

    /** The picture a visitor attached, for the owner only (never public). */
    public function attachment(Request $request, string $tenantId, int $leadId): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $path = $this->leads->attachmentPath($request->user(), $tenant, $leadId);
        $download = $request->boolean('download');

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="lead-'.$leadId.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
        ]);
    }

    /** The filtered leads as a CSV file (opens in Excel and Google Sheets). */
    public function export(Request $request, string $tenantId): StreamedResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        [$status, $kind, $search] = $this->filters($request);
        $user = $request->user();
        $name = 'leads-'.($tenant->slug ?: 'site').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($user, $tenant, $status, $kind, $search): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Received', 'Form', 'Type', 'Name', 'Email', 'Phone', 'Message', 'Details', 'Page', 'Status']);
            $this->leads->each($user, $tenant, $status, $kind, $search, function (SiteLead $lead) use ($out): void {
                $details = collect($lead->fields)->map(fn ($v, $k) => $k.': '.$v)->implode('; ');
                fputcsv($out, array_map([self::class, 'cell'], [
                    $lead->created_at->format('Y-m-d H:i'), $lead->form_title, SiteLead::kindLabel($lead->kind), $lead->name,
                    $lead->email, $lead->phone, (string) $lead->message, $details, $lead->source_url, $lead->status,
                ]));
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell a spreadsheet will not run as a formula (=, +, -, @ at the start). */
    public static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** @return array{0: ?string, 1: ?string, 2: string} */
    private function filters(Request $request): array
    {
        $status = $request->query('status');
        $kind = $request->query('kind');

        return [
            is_string($status) && in_array($status, SiteLead::STATUSES, true) ? $status : null,
            is_string($kind) && in_array($kind, SiteLead::KINDS, true) ? $kind : null,
            mb_substr(trim((string) (is_string($request->query('q')) ? $request->query('q') : '')), 0, 80),
        ];
    }
}
