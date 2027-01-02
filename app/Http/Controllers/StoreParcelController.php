<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SendParcelRequest;
use App\Jobs\FollowCourier;
use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Platform\CourierCatalog;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Services\Shipping\Carriers\Option;
use App\Services\Shipping\CourierDesk;
use App\Services\Shipping\ParcelFinder;
use App\Services\Shipping\ParcelLog;
use App\Services\Shipping\ParcelOrders;
use App\Services\Shipping\Parcels;
use App\Services\Shipping\OwnCourier;
use App\Services\Shipping\ParcelWork;
use App\Services\Shipping\ShipFees;
use App\Services\SiteBusiness;
use App\Shipping\ParcelStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Store → Parcels: sending orders with the seller's own couriers, and everything about each parcel. */
final class StoreParcelController extends Controller
{
    public function __construct(private readonly Parcels $parcels, private readonly CourierDesk $desk, private readonly ParcelOrders $orders, private readonly ParcelLog $log, private readonly ShipFees $fees) {}

    public function index(Request $r, string $tenantId): View
    {
        $site = $this->site($tenantId);
        $find = ParcelFinder::asked($r);
        $mine = static fn () => Parcel::query()->where('tenant_id', $site->id);

        return view('admin.parcels.index', [
            'tenant' => $site, 'find' => $find, 'counts' => ParcelFinder::groups(ParcelFinder::apply($mine(), $find, false)), 'accounts' => $this->desk->of($site), 'any' => $mine()->exists(),
            'parcels' => ParcelFinder::apply($mine()->with('account:id,name'), $find)->orderByDesc('id')->paginate(10)->withQueryString(),
        ]);
    }

    public function show(string $tenantId, string $parcel): View
    {
        $site = $this->site($tenantId);
        $parcel = $this->parcel($site, $parcel);

        return view('admin.parcels.show', ['tenant' => $site, 'parcel' => $parcel, 'log' => $this->log->ofOrder($site->id, $parcel->order_id), 'shown' => ParcelLog::isShown($parcel)]);
    }

    public function create(Request $r, string $tenantId, int $orderId): View|RedirectResponse
    {
        $site = $this->site($tenantId);
        $found = $this->orders->read($site, $orderId);
        if ($has = Parcels::of($site, $orderId)) {
            return redirect()->route('admin.parcels.show', [$site->id, $has->uid]);
        }
        $order = $found['order'];
        $cash = ParcelOrders::cash($order);
        $accounts = $this->desk->of($site);
        $fee = $this->fees->of($site->owner_id)[$cash > 0 ? 'cod' : 'prepaid'];
        $money = $site->owner_id === null ? 0 : $this->fees->available((int) $site->owner_id);
        $ready = $accounts->filter(fn (CourierAccount $a): bool => $this->parcels->closed($site, $a) === null)->values();
        $quote = $r->session()->get('quote');

        return view('admin.parcels.create', [
            'tenant' => $site, 'order' => $order, 'grams' => $found['grams'], 'cash' => $cash, 'accounts' => $ready, 'fee' => $fee, 'money' => $money, 'quote' => is_array($quote) ? $quote : null, 'hold' => app(OwnCourier::class)->standard()['back'],
            'needs' => array_values(array_filter([
                ($why = ParcelOrders::problem($order)) ? ['ok' => false, 'text' => $why, 'fix' => ['Open the order', route('admin.orders.show', [$site->id, $orderId])]] : null,
                $ready->isEmpty() ? ['ok' => false, 'text' => $accounts->isEmpty() ? 'Connect your courier account first.' : $this->parcels->closed($site, $accounts->first()), 'fix' => ['Courier accounts', route('admin.couriers.index', $site->id)]] : null,
                $fee > $money && $ready->isNotEmpty() && ! $ready->contains(fn (CourierAccount $a): bool => $a->isOurs()) ? ['ok' => false, 'text' => 'The fee is '.\App\Support\Money::format($fee).', and the wallet has '.\App\Support\Money::format($money).' to spend.', 'fix' => ['Add money', route('wallet.index').'#add-money']] : null,
            ])),
        ]);
    }

    /** What the courier offers for this parcel. Nothing is booked. */
    public function quote(SendParcelRequest $r, string $tenantId, int $orderId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, (int) $r->validated('account'));
        if ($why = $this->parcels->closed($site, $account)) {
            throw ValidationException::withMessages(['account' => $why]);
        }
        $order = $this->orders->read($site, $orderId)['order'];
        if ($why = ParcelOrders::problem($order)) {
            throw ValidationException::withMessages(['order' => $why]);
        }
        $box = $r->box();
        $parcel = new Parcel(['reference' => 'QUOTE', 'value_minor' => (int) $order->total_minor, 'cod_minor' => ParcelOrders::cash($order), 'grams' => $box['grams'], 'length_cm' => $box['length'], 'width_cm' => $box['width'], 'height_cm' => $box['height']]);
        $c = $this->orders->consignment($order, $parcel);
        $carrier = CourierCatalog::carrier($account->courier);
        try {
            $options = $carrier->options($account, $c);
            $goes = $options === [] ? $carrier->serves($account, $c->pincode, $c->isCod()) : true;
        } catch (CourierFailed $e) {
            throw ValidationException::withMessages(['account' => app(ParcelWork::class)->clean($e->getMessage(), $account, $c)]);
        }
        $quote = ['account' => $account->id, 'goes' => $goes, 'pincode' => $c->pincode, 'name' => $account->name, 'options' => array_map(static fn (Option $o): array => (array) $o, array_slice($options, 0, 40))];

        return redirect()->route('admin.parcels.create', [$site->id, $orderId])->withInput()->with('quote', $quote);
    }

    public function store(SendParcelRequest $r, string $tenantId, int $orderId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $account = $this->desk->find($site, (int) $r->validated('account'));
        // With our own courier the seller sees the prices and picks one before anything is paid.
        if ($account->isOurs() && OwnCourier::chosen($r->box()['option'])[1] === null) {
            return $this->quote($r, $tenantId, $orderId)->with('status', 'Choose a courier, then send the order.');
        }
        $parcel = $this->parcels->send($r->user(), $site, $orderId, $account, $r->box());

        return $this->told($site, $parcel);
    }

    public function bulk(Request $r, string $tenantId): View
    {
        $site = $this->site($tenantId);
        $accounts = $this->desk->of($site);

        return view('admin.parcels.bulk', [
            'tenant' => $site, 'fees' => $this->fees->of($site->owner_id), 'money' => $site->owner_id === null ? 0 : $this->fees->available((int) $site->owner_id),
            'accounts' => $accounts->filter(fn (CourierAccount $a): bool => $this->parcels->closed($site, $a) === null)->values(), 'hasAccounts' => $accounts->isNotEmpty(),
        ] + $this->orders->waiting($site, Parcels::MOST));
    }

    /** Each order is its own step: one that is refused keeps none of the others from going out. */
    public function storeBulk(Request $r, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $data = $r->validate(['account' => ['required', 'integer'], 'orders' => ['required', 'array', 'max:'.Parcels::MOST], 'orders.*' => ['integer', 'distinct']],
            ['account.*' => 'Choose a courier account.', 'orders.max' => 'Send up to '.Parcels::MOST.' orders at once.', 'orders.*' => 'Tick at least one order.']);
        $account = $this->desk->find($site, (int) $data['account']);
        if ($why = $this->parcels->closed($site, $account)) {
            throw ValidationException::withMessages(['account' => $why]);
        }
        $box = $account->setting('box', []) + ['length' => 20, 'width' => 15, 'height' => 10];
        $sent = 0;
        $not = [];
        foreach ($data['orders'] as $id) {
            try {
                $this->parcels->send($r->user(), $site, (int) $id, $account, ['grams' => $this->orders->read($site, (int) $id)['grams']] + $box, false);
                $sent++;
            } catch (ValidationException $e) {
                $not[$this->orders->read($site, (int) $id)['order']->order_number] = $e->validator->errors()->first();
                if (isset($e->errors()['wallet'])) {
                    break; // the next ones cost the same
                }
            }
        }
        $left = count($data['orders']) - $sent - count($not);
        $back = redirect()->route('admin.parcels.index', $site->id)->with('not_sent', $not)->with('not_tried', $left);

        return $sent > 0 ? $back->with('status', $sent.' '.($sent === 1 ? 'order is' : 'orders are').' being booked with '.$account->name.'. This takes a few minutes; you can leave this page.') : $back;
    }

    public function refresh(Request $r, string $tenantId, string $parcel): RedirectResponse
    {
        $site = $this->site($tenantId);

        return back()->with('status', $this->parcels->refresh($r->user(), $site, $this->parcel($site, $parcel)));
    }

    public function refreshAll(Request $r, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $moving = Parcel::query()->where('tenant_id', $site->id)->whereIn('state', ParcelStates::MOVING)->where(static fn ($q) => $q->whereNull('asked_at')->orWhere('asked_at', '<=', now()->subMinutes(5)));
        $accounts = (clone $moving)->distinct()->pluck('account_id');
        $n = $moving->update(['next_at' => now()]);
        $accounts->each(static fn (int $id) => FollowCourier::dispatch($id));

        return back()->with('status', $n === 0 ? 'Everything was asked about in the last five minutes.' : 'Asking the couriers about '.$n.' '.($n === 1 ? 'parcel' : 'parcels').'. Load this page again in a minute.');
    }

    public function cancel(Request $r, string $tenantId, string $parcel): RedirectResponse
    {
        $site = $this->site($tenantId);
        $parcel = $this->parcel($site, $parcel);
        $this->parcels->cancel($r->user(), $site, $parcel);

        return back()->with('status', 'The parcel of '.$parcel->order_number.' is cancelled.'.($parcel->fee_state === Parcel::FEE_BACK ? ' The fee is back in the wallet.' : ''));
    }

    /** What the seller saw in their courier account, after an unclear booking. */
    public function settle(Request $r, string $tenantId, string $parcel): RedirectResponse
    {
        $site = $this->site($tenantId);
        $parcel = $this->parcel($site, $parcel);
        $data = $r->validate(['found' => ['required', 'in:yes,no'], 'awb' => ['nullable', 'required_if:found,yes', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-]+$/']],
            ['found.*' => 'Say whether the parcel is there.', 'awb.*' => 'Enter its tracking number: letters, numbers and hyphens only.']);
        $data['found'] === 'yes' ? $this->parcels->exists($r->user(), $site, $parcel, $data['awb']) : $this->parcels->missing($r->user(), $site, $parcel);

        return redirect()->route('admin.parcels.show', [$site->id, $parcel->uid])->with('status', $data['found'] === 'yes' ? 'Saved. We follow this parcel now.' : 'Saved. The order can be sent again.');
    }

    public function label(string $tenantId, string $parcel, SiteBusiness $business): Response|RedirectResponse|View
    {
        $site = $this->site($tenantId);
        $parcel = $this->parcel($site, $parcel);
        abort_unless($parcel->awb !== null && in_array($parcel->state, [ParcelStates::BOOKED, ParcelStates::PICKED_UP, ParcelStates::IN_TRANSIT, ParcelStates::OUT, ParcelStates::UNDELIVERED], true), 404);
        $url = $parcel->label_url;
        $pdf = null;
        if ($url === null) {
            try {
                $label = CourierCatalog::carrier($parcel->courier)->label($parcel->account, $parcel);
                [$url, $pdf] = [$label->url, $label->pdf];
            } catch (CourierFailed $e) {
                throw ValidationException::withMessages(['parcel' => app(ParcelWork::class)->clean($e->getMessage(), $parcel->account)])->redirectTo(route('admin.parcels.show', [$site->id, $parcel->uid]));
            }
        }
        if ($pdf !== null) {
            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$parcel->reference.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        if ($url !== null && preg_match('#^https://#i', $url) === 1) {
            return redirect()->away($url);
        }
        $order = $this->orders->read($site, $parcel->order_id)['order'];

        return view('admin.parcels.label', ['site' => $site, 'parcel' => $parcel, 'order' => $order, 'from' => $parcel->account->setting('pickup', []), 'gstin' => $business->of($site)['gstin'] ?? '']);
    }

    private function told(Tenant $site, Parcel $parcel): RedirectResponse
    {
        $to = redirect()->route('admin.parcels.show', [$site->id, $parcel->uid]);

        return match ($parcel->state) {
            ParcelStates::BOOKED => $to->with('status', $parcel->order_number.' is booked with '.$parcel->courierLabel().'. Print the label next.'),
            ParcelStates::FAILED => $to->withErrors(['parcel' => 'Not booked. '.$parcel->last_error]),
            ParcelStates::CHECKING => $to->withErrors(['parcel' => 'No clear answer came. We look it up before anything is booked again.']),
            default => $to->with('status', $parcel->order_number.' waits to be booked. We try again by ourselves.'),
        };
    }

    private function site(string $id): Tenant
    {
        $site = Tenant::query()->findOrFail($id);
        Gate::authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);

        return $site;
    }

    private function parcel(Tenant $site, string $uid): Parcel
    {
        return Parcel::query()->with('account')->where(['tenant_id' => $site->id, 'uid' => $uid])->firstOrFail();
    }
}
