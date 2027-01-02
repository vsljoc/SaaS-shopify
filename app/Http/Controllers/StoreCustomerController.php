<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Services\StoreCustomers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A store's customers, and the carts they left behind. */
final class StoreCustomerController extends Controller
{
    public function __construct(private readonly StoreCustomers $customers) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('admin.customers.index', ['site' => $site, 'search' => $q = $this->words($request), 'only' => $only = $this->only($request), 'customers' => $this->customers->customers($request->user(), $site, $q, $only)]);
    }

    public function show(Request $request, string $tenantId, int $customer): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('admin.customers.show', ['site' => $site] + $this->customers->customer($request->user(), $site, $customer));
    }

    public function export(Request $request, string $tenantId): StreamedResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->authorize($request, $site);
        [$user, $q, $only] = [$request->user(), $this->words($request), $this->only($request)];

        return response()->streamDownload(function () use ($user, $site, $q, $only): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Email', 'Phone', 'Wants emails', 'Orders', 'Spent', 'Last order', 'Since'], escape: '');
            $zone = \App\Support\Clock::of($site);
            $day = static fn ($at): string => $at === null ? '' : Carbon::parse($at)->setTimezone($zone)->format('Y-m-d');
            $this->customers->each($user, $site, $q, static fn (Customer $c) => fputcsv($out, array_map(SiteLeadController::cell(...), [
                (string) $c->name, (string) $c->email, (string) $c->phone, $c->marketing_opt_in ? 'yes' : 'no', (string) $c->orders_count, number_format($c->spent_minor / 100, 2, '.', ''), $day($c->last_order_at), $day($c->created_at),
            ]), escape: ''), $only);
            fclose($out);
        }, 'customers-'.$site->slug.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function carts(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('admin.customers.carts', ['site' => $site] + $this->customers->carts($request->user(), $site));
    }

    public function reminders(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validate(['on' => ['required', 'boolean'], 'hours' => ['required', 'integer', 'min:1', 'max:72'], 'coupon' => ['nullable', 'string', 'max:40']], ['hours.*' => 'Choose between 1 and 72 hours.']);
        $this->customers->saveReminders($request->user(), $site, ['on' => (bool) $data['on'], 'hours' => (int) $data['hours'], 'coupon' => $data['coupon'] ?? '']);

        return back()->with('status', $data['on'] ? 'Saved. Shoppers hear about a cart they left after '.$data['hours'].' hours.' : 'Saved. Nobody gets a reminder by itself.');
    }

    public function remind(Request $request, string $tenantId, int $cart): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->customers->remindOne($request->user(), $site, $cart);

        return back()->with('status', 'The reminder is sent.');
    }

    private function authorize(Request $request, Tenant $site): void
    {
        \Illuminate\Support\Facades\Gate::authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);
    }

    /** @return array{orders?: string, emails?: string} the filters of the list, without anything unknown */
    private function only(Request $request): array
    {
        return array_filter([
            'orders' => isset(StoreCustomers::ORDERED[(string) $request->string('orders')]) ? (string) $request->string('orders') : null,
            'emails' => in_array($request->query('emails'), ['yes', 'no'], true) ? $request->query('emails') : null,
        ]);
    }

    private function words(Request $request): string
    {
        $q = $request->query('q');

        return is_string($q) ? mb_substr(trim($q), 0, 80) : '';
    }
}
