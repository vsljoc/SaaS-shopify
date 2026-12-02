<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkspaceInvitationRequest;
use App\Http\Requests\RemoveWorkspaceMemberRequest;
use App\Models\Tenant;
use App\Services\WorkspaceInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceInvitationController extends Controller
{
    public function __construct(private readonly WorkspaceInvitationService $invitations) {}

    public function team(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        abort_unless($request->user()->can('invite', $site), 404);

        return view('common.team', [
            'site' => $site,
            'members' => $this->invitations->members($site, $request->user()),
        ]);
    }

    public function store(WorkspaceInvitationRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->invitations->invite($site, $request->user(), $request->validated('email'), $request->validated('role'));

        return back()->with('status', 'Invitation sent.');
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        abort_unless($this->invitations->accept($request->user(), $token), 404);

        return redirect()->route('dashboard')->with('status', 'Invitation accepted.');
    }

    public function showAccept(string $token): View
    {
        return view('common.accept-invitation', ['token' => $token]);
    }

    public function remove(RemoveWorkspaceMemberRequest $request, string $tenantId, int $memberId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->invitations->removeMember($site, $request->user(), $memberId);

        return back()->with('status', 'Member removed.');
    }
}
