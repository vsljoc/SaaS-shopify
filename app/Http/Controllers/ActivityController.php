<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who changed what: everything for the platform owner, and one site for the people who manage it. */
final class ActivityController extends Controller
{
    public function __construct(private readonly AuditLog $log) {}

    public function platform(Request $request): View
    {
        return view('activity', ['lines' => $this->log->lines($find = $this->find($request)), 'find' => $find, 'site' => null, 'backup' => app(\App\Services\BackupState::class)->read()]);
    }

    public function site(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        abort_unless($request->user()->can('manage', $site), 404);

        return view('activity', ['lines' => $this->log->lines($find = $this->find($request), $site), 'find' => $find, 'site' => $site]);
    }

    /** @return array{q?: ?string, from?: ?string, to?: ?string} */
    private function find(Request $request): array
    {
        return $request->validate(['q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
    }
}
