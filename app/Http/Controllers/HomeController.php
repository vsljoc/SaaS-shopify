<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Attention;
use App\Services\SiteOverviewService;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Tanent\Services\TenantServiceInterface;

/** Home (what needs you, from every tool) and the list of sites. */
final class HomeController extends Controller
{
    public function __construct(private readonly TenantServiceInterface $tenants, private readonly ToolSwitches $tools) {}

    public function home(Request $request, Attention $attention, WalletService $wallet): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $sites = $this->tenants->listOwned($user);
        $seen = $attention->for($user, $sites);

        return view('common.home', [
            'sites' => $sites,
            'facts' => $seen['sites'],
            'needs' => array_values(array_filter($seen['items'], static fn (array $i): bool => $i['level'] !== 'info')),
            'notes' => array_values(array_filter($seen['items'], static fn (array $i): bool => $i['level'] === 'info')),
            'toSend' => array_sum(array_column($seen['sites'], 'to_ship')),
            'today' => $seen['today'],
            'chats' => $seen['chats'],
            'spendable' => $this->tools->on('wallet') ? rescue(fn () => $wallet->spendable($wallet->account($user)), null, false) : null,
        ]);
    }

    public function sites(Request $request, SiteOverviewService $overview): View
    {
        $sites = $this->tenants->listOwned($request->user());

        return view('common.sites', ['sites' => $sites, 'overview' => $overview->forSites($sites)]);
    }
}
