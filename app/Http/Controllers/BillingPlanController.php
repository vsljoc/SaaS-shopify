<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\FeatureCatalog;
use App\Http\Requests\BillingPlanRequest;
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

    public function create(): View
    {
        return view('billing.plans.create', ['features' => FeatureCatalog::KEYS]);
    }

    public function store(BillingPlanRequest $request): RedirectResponse
    {
        $this->plans->create($request->user(), $request->validated());

        return redirect()->route('platform.plans.index')->with('status', 'Plan version created.');
    }
}
