<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\FeatureCatalog;
use App\Http\Requests\BillingPlanRequest;
use App\Models\BillingPlan;
use App\Services\Billing\AddonShelf;
use App\Services\Billing\PlanCosts;
use App\Services\Billing\SuggestedPlans;
use App\Services\BillingPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The platform owner's plans: on sale or not, edit, copy, delete. Add-ons are on the same screen. */
class BillingPlanController extends Controller
{
    public function __construct(private readonly BillingPlanService $plans) {}

    public function index(Request $request, AddonShelf $shelf, SuggestedPlans $suggested, PlanCosts $costs): View
    {
        return view('billing.plans.index', [
            'plans' => $this->plans->list($request->user())->groupBy(fn (BillingPlan $p): string => $p->category.'/'.$p->code)->sortBy(fn ($versions): int => (int) $versions->first()->priceFor('INR', 'monthly'))->groupBy(fn ($versions): string => $versions->first()->category),
            'customers' => $this->plans->customers($request->user()),
            'addons' => $shelf->list(), 'buyers' => $shelf->buyers(), 'todo' => $shelf->toDo(),
            'suggested' => $suggested->missing(), 'costs' => $costs, 'losses' => $costs->losses(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('billing.plans.form', ['groups' => FeatureCatalog::groups(), 'plan' => null, 'buyers' => 0]);
    }

    public function store(BillingPlanRequest $request): RedirectResponse
    {
        $plan = $this->plans->create($request->user(), $request->plan());

        return $this->back($plan->name.' is ready and '.($plan->active ? 'on sale.' : 'switched off. Switch it on to sell it.'));
    }

    public function edit(Request $request, BillingPlan $plan): View
    {
        abort_if($plan->deleted_at !== null, 404);

        return view('billing.plans.form', ['groups' => FeatureCatalog::groups(), 'plan' => $plan->load(['prices', 'features']), 'buyers' => $this->plans->customers($request->user())[$plan->id] ?? 0]);
    }

    public function update(BillingPlanRequest $request, BillingPlan $plan): RedirectResponse
    {
        abort_if($plan->deleted_at !== null, 404);
        [$saved, $new] = $this->plans->update($request->user(), $plan, $request->plan());

        return $this->back($saved->name.' is saved.'.($new ? ' Who has it already keeps the old price and limits; new buyers get these.' : ''), $saved);
    }

    public function copy(Request $request, BillingPlan $plan): RedirectResponse
    {
        $copy = $this->plans->copy($request->user(), $plan);

        return $this->back($copy->name.' is there, switched off. Edit it, then switch it on.', $copy);
    }

    public function active(Request $request, BillingPlan $plan): RedirectResponse
    {
        abort_if($plan->deleted_at !== null, 404);
        $on = $request->boolean('active');
        if ($on && ($why = app(PlanCosts::class)->plan($plan))) {
            return redirect()->to(route('platform.plans.index').'#plan-'.$plan->id)->withErrors(['plan' => $plan->name.' is not on sale. '.$why]);
        }
        $this->plans->setActive($request->user(), $plan, $on);

        return $this->back($plan->name.($on ? ' is on sale now.' : ' is not sold any more. Who has it keeps it, and it still renews.'), $plan);
    }

    public function destroy(Request $request, BillingPlan $plan): RedirectResponse
    {
        $has = $this->plans->delete($request->user(), $plan);

        return $has > 0
            ? redirect()->route('platform.plans.index')->withErrors(['plan' => $has.' '.($has === 1 ? 'site has' : 'sites have').' '.$plan->name.' now, so it cannot be deleted. Switch it off to stop selling it.'])
            : $this->back($plan->name.' is deleted.');
    }

    public function suggested(SuggestedPlans $suggested): RedirectResponse
    {
        $added = $suggested->add();

        return $this->back($added === 0 ? 'They are all there already.' : $added.' added, all switched off. Look at the prices, then switch on what you want to sell.');
    }

    /** To the list, and there to the plan it was about. */
    private function back(string $status, ?BillingPlan $plan = null): RedirectResponse
    {
        return redirect()->to(route('platform.plans.index').($plan ? '#plan-'.$plan->id : ''))->with('status', $status);
    }
}
