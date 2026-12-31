<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\FeatureCatalog;
use App\Http\Requests\BillingPlanRequest;
use App\Models\BillingPlan;
use App\Services\BillingPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingPlanController extends Controller
{
    public function __construct(private readonly BillingPlanService $plans) {}

    public function index(Request $request): View
    {
        return view('billing.plans.index', ['plans' => $this->plans->list($request->user())]);
    }

    public function create(Request $request): View
    {
        // The newest version of each plan, so the form can suggest the next version number.
        $latest = $this->plans->list($request->user())
            ->unique(fn (BillingPlan $plan): string => $plan->category.'/'.$plan->code)
            ->values();

        // "New version" of a plan starts from what its newest version has.
        $from = $latest->firstWhere('id', (string) $request->query('from', ''));

        return view('billing.plans.create', ['groups' => FeatureCatalog::groups(), 'latest' => $latest, 'from' => $from]);
    }

    public function store(BillingPlanRequest $request): RedirectResponse
    {
        $plan = $this->plans->create($request->user(), $request->plan());

        return redirect()->route('platform.plans.index')->with('status', sprintf(
            'Plan version created. %s version %d is %s.',
            $plan->name, $plan->version, $plan->active ? 'active' : 'inactive',
        ));
    }
}
