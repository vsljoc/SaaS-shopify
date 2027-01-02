<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\FeatureCatalog;
use App\Services\Ai\AiCredits;
use App\Services\Billing\Addons;
use App\Services\Billing\PlanCheckout;
use App\Services\Billing\Trials;
use App\Services\Billing\WalletBilling;
use App\Services\Platform\DripMails;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Plans, add-ons and paying on one page (resources/js/checkout.js). Everything the page needs comes with it, so choosing
 * costs no request; only paying does. It has its own small layout: no menu, no alerts, nothing else to wait for.
 */
final class BillingCheckoutController extends Controller
{
    public function __construct(
        private readonly AiCredits $credits,
        private readonly WalletBilling $billing,
        private readonly Addons $addons,
        private readonly PlanCheckout $checkout,
        private readonly WalletService $wallet,
        private readonly ToolSwitches $tools,
        private readonly Trials $trials,
    ) {}

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);

        return $this->credits->workspace($r->user(), $r->input('workspace'));
    }

    public function show(Request $r): Response|RedirectResponse
    {
        $workspace = $this->workspace($r);
        if ((int) $workspace->owner_id !== (int) $r->user()->id) {
            return redirect()->route('billing.index', ['workspace' => $workspace->id])->with('status', 'Only the owner of '.$workspace->name.' can change its plan.');
        }
        $categories = $this->billing->categories($workspace->id);
        // What they have already comes first: a shop sees the plans for shops on top.
        $plans = $this->billing->catalog();
        if (count($categories) === 1) {
            $plans = $plans->partition('category', $categories[0])->collapse()->values();
        }
        $sub = $this->billing->current($workspace->id);
        // Who is on a plan that is not sold any more can still add to it.
        $own = $sub && $sub->price_minor !== null && ! $plans->contains('id', $sub->plan_id) ? $this->ownPlan($sub) : null;
        $shown = $own ? collect([$own])->concat($plans) : $plans;
        $asked = (string) $r->query('plan', '');
        $chosen = $shown->firstWhere('id', $asked)?->id ?? ($sub && $sub->price_minor !== null ? $sub->plan_id : null) ?? $plans->firstWhere('highlighted', true)?->id ?? $plans->first()?->id;
        $interval = in_array($r->query('interval'), ['monthly', 'annual'], true) ? $r->query('interval') : ($sub?->interval ?? 'monthly');

        return response()->view('billing.checkout', [
            'workspace' => $workspace, 'workspaces' => $this->credits->workspaces($r->user())->where('owner_id', $r->user()->id)->values(),
            'plans' => $shown, 'chosen' => $chosen, 'interval' => $interval, 'sub' => $sub,
            'works' => $works = $this->works($shown), 'free' => $this->free($works),
            'addons' => $this->shelf($workspace->id, $categories, $sub)->each(function (object $a) use ($r): void {
                // Chosen in the cart, before there was an account (App\Services\SalesCart).
                $a->start = max((int) $a->have, min((int) $r->input('addons.'.$a->id, 0), (int) ($a->most ?? 1000)));
            }), 'ways' => $this->wallet->waysToPay($r->user()),
            'trial' => $plans->isNotEmpty() && ($days = $this->trials->days()) > 0 && $this->trials->refusal($r->user(), $workspace->id) === null ? $days : 0, 'caps' => $this->trials->terms()['caps'],
            'state' => $this->state($r, $workspace->id, $shown, $sub), 'reference' => (string) Str::uuid(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function pay(Request $r): JsonResponse
    {
        $workspace = $this->workspace($r);
        $d = $r->validate([
            'plan' => ['required', 'uuid'], 'interval' => ['required', Rule::in(array_keys(WalletBilling::INTERVALS))], 'reference' => ['required', 'uuid'],
            'due' => ['required', 'integer'], 'provider' => ['nullable', Rule::in(array_keys(\App\Payments\Gateways::PROVIDERS))], 'addons' => ['sometimes', 'array', 'max:60'], 'addons.*' => ['integer', 'min:0', 'max:1000'],
        ]);
        $wanted = array_filter($d['addons'] ?? [], static fn ($many, $id): bool => Str::isUuid($id), ARRAY_FILTER_USE_BOTH);
        try {
            $result = $this->checkout->start($r->user(), $workspace, $d['plan'], $d['interval'], $wanted, $d['reference'], (int) $d['due'], $d['provider'] ?? null);
        } catch (ValidationException $e) {
            // With fresh numbers the page can go on without being loaded again.
            $categories = $this->billing->categories($workspace->id);

            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors(), 'state' => $this->state($r, $workspace->id, $this->billing->catalog(), $this->billing->current($workspace->id))], 422);
        }
        if (isset($result['invoice'])) {
            return response()->json(['done' => route('billing.checkout.done', $result['invoice']->id)]);
        }

        if (isset($result['pay']['go'])) {
            return response()->json(['go' => $result['pay']['go']]);
        }

        return response()->json(['pay' => [
            'key' => $result['pay']['key'], 'order_id' => $result['pay']['order_id'], 'amount' => $result['pay']['amount'], 'currency' => WalletBilling::CURRENCY,
            'name' => config('platform.name'), 'prefill' => ['name' => $r->user()->name, 'email' => $r->user()->email],
        ], 'paid' => route('billing.checkout.paid', $d['reference']), 'status' => route('billing.checkout.status', $d['reference'])]);
    }

    /** The chosen plan for some days, without paying. */
    public function trial(Request $r, DripMails $mails): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $d = $r->validate(['plan' => ['required', 'uuid']], ['plan.*' => 'Choose a plan first.']);
        $sub = $this->trials->start($r->user(), $workspace->id, $d['plan']);
        app(\App\Services\SalesCart::class)->clear($r, $r->user());
        rescue(fn () => $mails->trialStarted($r->user(), $sub));

        return redirect()->route('billing.index', ['workspace' => $workspace->id])->with('status', 'Your free trial runs until '.\Illuminate\Support\Carbon::parse($sub->period_ends_at)->format('j M Y').'. Nothing is charged when it ends.');
    }

    /** The payment window says the buyer paid. */
    public function paid(Request $r, string $id): JsonResponse
    {
        $d = $r->validate(['razorpay_payment_id' => ['required', 'string', 'max:80'], 'razorpay_order_id' => ['required', 'string', 'max:80'], 'razorpay_signature' => ['required', 'string', 'max:200']]);

        return $this->standing($this->checkout->paid($r->user(), $id, $d));
    }

    public function status(Request $r, string $id): JsonResponse
    {
        return $this->standing($this->checkout->status($r->user(), $id));
    }

    public function done(Request $r, string $invoice): Response
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $row = $db->table('billing_invoices')->where('id', $invoice)->where('payer_user_id', $r->user()->id)->first();
        abort_unless($row !== null, 404);
        app(\App\Services\SalesCart::class)->clear($r, $r->user());

        return response()->view('billing.checkout-done', [
            'invoice' => $row, 'lines' => json_decode($row->lines ?? '[]', true), 'plan' => $db->table('billing_plans')->where('id', $row->plan_id)->value('name'),
            'workspace' => $db->table('workspaces')->where('id', $row->workspace_id)->first(),
            'services' => $db->table('billing_workspace_addons')->where('workspace_id', $row->workspace_id)->whereNull('feature_key')->whereNull('done_at')->whereIn('name', array_column(json_decode($row->lines ?? '[]', true), 'name'))->exists(),
            'sub' => $this->billing->current($row->workspace_id),
        ])->header('Cache-Control', 'no-store, private');
    }

    // -------------------------------------------------------------------------------------------

    private function standing(object $row): JsonResponse
    {
        return response()->json(match ($row->status) {
            'done' => ['done' => route('billing.checkout.done', $row->invoice_id)],
            'failed' => ['failed' => $row->message],
            default => ['wait' => true],
        })->header('Cache-Control', 'no-store, private');
    }

    private function ownPlan(object $sub): ?object
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $plan = $db->table('billing_plans')->where('id', $sub->plan_id)->first();
        if ($plan) {
            $plan->prices = [$sub->interval => (int) $sub->price_minor];
            $plan->features = $db->table('billing_plan_features')->where('plan_id', $plan->id)->where('enabled', true)->get()->keyBy('feature_key');
        }

        return $plan;
    }

    /** What the page counts with. The server counts again before anything is paid. @return array<string, mixed> */
    private function state(Request $r, string $workspace, Collection $plans, ?object $sub): array
    {
        $account = $this->wallet->account($r->user());
        [$left, $whole] = $sub && $sub->price_minor !== null ? WalletBilling::hours($sub) : [0, 0];

        return [
            'plans' => $plans->mapWithKeys(fn (object $p): array => [$p->id => ['name' => $p->name, 'prices' => $p->prices]])->all(),
            'current' => $sub && $sub->price_minor !== null ? ['plan' => $sub->plan_id, 'interval' => $sub->interval, 'price' => (int) $sub->price_minor, 'left' => $left, 'whole' => $whole,
                'renews' => $sub->auto_renew && ! $sub->cancelled_at, 'ends' => \Illuminate\Support\Carbon::parse($sub->period_ends_at)->format('j M Y')] : null,
            'credit' => $this->billing->credit($sub),
            'wallet' => $this->wallet->spendable($account), 'closing' => $this->wallet->closing((int) $r->user()->id), 'card' => $this->checkout->takesPayments(),
            'ends' => ['monthly' => now()->addMonthNoOverflow()->format('j M Y'), 'annual' => now()->addYearNoOverflow()->format('j M Y')],
        ];
    }

    /** Add-ons on sale, and those this workspace has although they are not sold any more. @param list<string> $categories */
    private function shelf(string $workspace, array $categories, ?object $sub): Collection
    {
        $held = $sub ? $this->addons->held($workspace) : collect();
        $offered = $this->addons->offered($categories)->reject(fn (object $a): bool => $a->feature_key !== null && $this->tools->hidesFeature($a->feature_key))
            ->each(function (object $a) use ($held): void {
                $a->have = (int) $held->where('addon_id', $a->id)->sum('quantity');
            });
        $gone = $held->whereNotNull('addon_id')->whereNotIn('addon_id', $offered->pluck('id'))->groupBy('addon_id')->map(function (Collection $rows): object {
            $first = clone $rows->first();
            $first->have = $first->most = (int) $rows->sum('quantity');
            $first->id = $first->addon_id;
            $first->summary = null;

            return $first;
        })->values();

        return $offered->concat($gone)->values();
    }

    /** The features that at least one of these plans has and that the tool really looks at. @return array<string, list<string>> by group */
    private function works(Collection $plans): array
    {
        return collect(FeatureCatalog::groups())->map(fn (array $keys): array => array_values(array_filter($keys, fn (string $key): bool => in_array($key, FeatureCatalog::WORKS, true)
            && ! $this->tools->hidesFeature($key) && $plans->contains(fn (object $p): bool => $p->features->has($key)))))->filter()->all();
    }

    /** What the same features are without a plan. @param array<string, list<string>> $works @return array<string, ?string> */
    private function free(array $works): array
    {
        $free = config('platform_billing.free') + array_filter((array) config('platform_billing.free_tools'));

        return collect($works)->flatten()->mapWithKeys(static function (string $key) use ($free): array {
            if (! array_key_exists($key, $free)) {
                return [$key => null];
            }

            return [$key => $free[$key] === 0 ? null : (FeatureCatalog::unit($key) === null ? 'Yes' : FeatureCatalog::amount($key, $free[$key]))];
        })->all();
    }
}
