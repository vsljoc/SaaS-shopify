<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SiteLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The owner of a site gives it to somebody else, deletes it or brings it back. */
final class SiteOwnershipController extends Controller
{
    public function __construct(private readonly SiteLifecycle $life) {}

    public function show(Request $request, string $tenantId): View
    {
        $site = $this->mine($request, $tenantId, 'active');

        return view('sites.ownership', ['site' => $site, 'offer' => $this->life->offered($site)]);
    }

    public function offer(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->mine($request, $tenantId, 'active');
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'stays' => ['nullable', 'boolean'], 'password' => ['required', 'string', 'max:200']],
            ['email.*' => 'Enter the email address of the new owner.', 'password.*' => 'Type your password.']);
        $this->life->offer($request->user(), $site, $data['password'], $data['email'], (bool) ($data['stays'] ?? false));

        return redirect()->route('sites.ownership', $site->id)->with('status', 'We wrote to '.mb_strtolower(trim($data['email'])).'. You stay the owner until they accept.');
    }

    public function withdraw(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->mine($request, $tenantId, 'active');
        $this->life->withdraw($request->user(), $site);

        return redirect()->route('sites.ownership', $site->id)->with('status', 'The offer is withdrawn. Its link does not work any more.');
    }

    public function destroy(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->mine($request, $tenantId, 'active');
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:200']], ['name.*' => 'Type the name of the site.', 'password.*' => 'Type your password.']);
        $this->life->close($request->user(), $site, $data['password'], $data['name']);

        return redirect()->route('sites.index')->with('status', $site->store_name.' is deleted. You can bring it back until '.$this->life->goneOn($site)->local()->format('j F Y').'.');
    }

    public function restore(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->mine($request, $tenantId, SiteLifecycle::CLOSED);
        $this->life->restore($request->user(), $site);

        return redirect()->route('sites.index')->with('status', $site->store_name.' is back online. Its plan does not renew by itself; switch that on under Plans and billing.');
    }

    public function showOffer(Request $request, string $token): View
    {
        $found = $this->life->find($request->user(), $token);

        return view('common.handover', ['token' => $token, 'found' => $found, 'refusal' => $found ? $this->life->refusal($request->user(), $found->site) : null]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $site = $this->life->accept($request->user(), $token);

        return redirect()->route('sites.index')->with('status', $site->store_name.' is yours now.');
    }

    private function mine(Request $request, string $tenantId, string $status): Tenant
    {
        $site = Tenant::query()->findOrFail($tenantId);
        abort_unless($this->life->owns($request->user(), $site) && $site->status === $status && ! $this->life->special($site), 404);

        return $site;
    }
}
