<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BillingAddonRequest;
use App\Models\BillingAddon;
use App\Services\Billing\AddonShelf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The platform owner's add-ons, listed on the screen of the plans. The route asks for manage-billing-catalog. */
final class BillingAddonController extends Controller
{
    public function __construct(private readonly AddonShelf $shelf) {}

    public function create(): View
    {
        return view('billing.plans.addon-form', ['addon' => null, 'buyers' => 0]);
    }

    public function store(BillingAddonRequest $request): RedirectResponse
    {
        $addon = BillingAddon::create($request->addon());

        return $this->back($addon->name.' is ready and '.($addon->active ? 'on sale.' : 'switched off. Switch it on to sell it.'), $addon);
    }

    public function edit(BillingAddon $addon): View
    {
        return view('billing.plans.addon-form', ['addon' => $addon, 'buyers' => $this->shelf->buyers()[$addon->id] ?? 0]);
    }

    public function update(BillingAddonRequest $request, BillingAddon $addon): RedirectResponse
    {
        $addon->update($request->addon());

        return $this->back($addon->name.' is saved. Who has it already keeps the price and the size they bought.', $addon);
    }

    public function copy(BillingAddon $addon): RedirectResponse
    {
        $copy = $this->shelf->copy($addon);

        return $this->back($copy->name.' is there, switched off. Edit it, then switch it on.', $copy);
    }

    public function active(Request $request, BillingAddon $addon): RedirectResponse
    {
        if ($request->boolean('active') && ($why = app(\App\Services\Billing\PlanCosts::class)->addon($addon))) {
            return redirect()->to(route('platform.plans.index').'#addon-'.$addon->id)->withErrors(['addon' => $addon->name.' is not on sale. '.$why]);
        }
        $addon->update(['active' => $request->boolean('active')]);

        return $this->back($addon->name.($addon->active ? ' is on sale now.' : ' is not sold any more. Who has it keeps it, and it still renews.'), $addon);
    }

    public function destroy(BillingAddon $addon): RedirectResponse
    {
        $has = $this->shelf->delete($addon);

        return $has > 0
            ? redirect()->to(route('platform.plans.index').'#add-ons')->withErrors(['addon' => $has.' '.($has === 1 ? 'site pays' : 'sites pay').' for '.$addon->name.' now, so it cannot be deleted. Switch it off to stop selling it.'])
            : $this->back($addon->name.' is deleted.');
    }

    /** A service that was paid is done. */
    public function done(string $held): RedirectResponse
    {
        abort_unless($this->shelf->done($held), 404);

        return $this->back('Marked as done.');
    }

    private function back(string $status, ?BillingAddon $addon = null): RedirectResponse
    {
        return redirect()->to(route('platform.plans.index').($addon ? '#addon-'.$addon->id : '#add-ons'))->with('status', $status);
    }
}
