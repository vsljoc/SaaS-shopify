<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkspaceInvitationRequest;
use App\Http\Requests\RemoveWorkspaceMemberRequest;
use App\Http\Requests\RevokeWorkspaceInvitationRequest;
use App\Models\Tenant;
use App\Services\WorkspaceInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkspaceInvitationController extends Controller
{
    public function __construct(private readonly WorkspaceInvitationService $invitations) {}

    public function team(Request $request, string $tenantId): View|Response
    {
        $site = Tenant::query()->findOrFail($tenantId);
        if (! $request->user()->can('invite', $site)) {
            // A member who is not the owner sees why the team is closed to them; anyone else gets 404.
            $notice = $site->status === 'active' ? $this->invitations->memberNotice($site, $request->user()) : null;
            abort_if($notice === null, 404);

            return response()->view('common.team', ['site' => $site, 'locked' => true] + $notice, 403);
        }

        return view('common.team', [
            'site' => $site,
            'locked' => false,
            'members' => $this->invitations->members($site, $request->user()),
            'pending' => $this->invitations->pending($site, $request->user()),
            'room' => $this->invitations->room($site, $request->user()),
        ]);
    }

    public function store(WorkspaceInvitationRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $email = strtolower(trim((string) $request->validated('email')));
        $this->invitations->invite($site, $request->user(), $email, $request->validated('role'));

        return back()->with('status', 'Invitation sent to '.$email.'. The link works for 7 days.');
    }

    public function revoke(RevokeWorkspaceInvitationRequest $request, string $tenantId, int $invitationId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->invitations->revoke($site, $request->user(), $invitationId);

        return back()->with('status', 'Invitation withdrawn. Its link no longer works.');
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        abort_unless($this->invitations->accept($request->user(), $token), 404);

        return redirect()->route('dashboard')->with('status', 'Invitation accepted.');
    }

    public function showAccept(Request $request, string $token): View
    {
        return view('common.accept-invitation', [
            'token' => $token,
            'review' => $this->invitations->review($request->user(), $token),
        ]);
    }

    /** Calendar, chats and stock belong to the owner's account, not to the site. */
    public function account(Request $request, string $tenantId, int $memberId): RedirectResponse
    {
        $access = $request->validate(['access' => ['required', Rule::in(['none', 'staff', 'admin'])]], ['access.*' => 'Choose what this person may do.'])['access'];
        $this->invitations->setAccount(Tenant::query()->findOrFail($tenantId), $request->user(), $memberId, $access === 'none' ? null : $access);

        return back()->with('status', 'Access saved.');
    }

    public function remove(RemoveWorkspaceMemberRequest $request, string $tenantId, int $memberId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->invitations->removeMember($site, $request->user(), $memberId);

        return back()->with('status', 'Member removed.');
    }
}
