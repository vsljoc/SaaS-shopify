<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Jobs\BookParcel;
use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Shipping\Carriers\Booking;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Platform\CourierCatalog;
use App\Services\ToolSwitches;
use App\Shipping\Couriers;
use App\Shipping\ParcelStates as S;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** What a seller does with parcels: send, cancel, ask for news, and say what became of an unclear booking. */
final class Parcels
{
    /** Orders sent together at most. */
    public const MOST = 100;

    public function __construct(private readonly ParcelOrders $orders, private readonly ParcelWork $work, private readonly ParcelLog $log, private readonly ShipFees $fees, private readonly ToolSwitches $tools, private readonly OwnCourier $own) {}

    /** What keeps this store from sending with this account. */
    public function closed(Tenant $site, CourierAccount $account): ?string
    {
        return match (true) {
            $account->tenant_id !== (string) $site->getKey() || $account->removed_at !== null => 'This courier account is not connected any more.',
            $account->status === CourierAccount::PAUSED => $account->name.' is paused. Switch it on first.',
            $account->status === CourierAccount::SETUP => 'Choose the pickup place of '.$account->name.' first.',
            $account->status === CourierAccount::PROBLEM => $account->name.' does not accept the keys. Enter them again first.',
            $account->isOurs() && ! $this->own->ready() => CourierCatalog::OURS_NAME.' can’t be used right now. Please try again later.',
            ! $this->tools->on('parcels.'.$account->courier) => $account->label().' is switched off right now.',
            $this->fees->of((int) $site->owner_id)['blocked'] => 'Sending parcels is switched off for your account. Please ask support.',
            default => null,
        };
    }

    /**
     * Makes the parcel and takes the fee in one step, then books it: at once, or by the queue when several go together.
     *
     * @param  array{grams: int, length: int, width: int, height: int, option?: ?string}  $box
     */
    public function send(User $actor, Tenant $site, int $orderId, CourierAccount $account, array $box, bool $atOnce = true): Parcel
    {
        $this->authorize($actor, $site);
        if ($why = $this->closed($site, $account)) {
            throw ValidationException::withMessages(['account' => $why]);
        }
        $order = $this->orders->read($site, $orderId)['order'];
        if ($why = ParcelOrders::problem($order)) {
            throw ValidationException::withMessages(['order' => $why]);
        }
        $cash = ParcelOrders::cash($order);
        $ours = $account->isOurs();
        if ($ours && $cash > 0 && ! $this->tools->on(OwnCourier::COD)) {
            throw ValidationException::withMessages(['order' => CourierCatalog::OURS_NAME.' takes only paid orders right now. Send this one with a courier account of your own, or record the payment first.']);
        }
        // With our own courier the price is asked for and taken when it is booked (OwnCourier::charge).
        $fee = $ours ? ['cod' => 0, 'prepaid' => 0] : $this->fees->of((int) $site->owner_id);
        [$service, $agreed] = $ours ? OwnCourier::chosen($box['option'] ?? null) : [$box['option'] ?? null, null];
        try {
            $parcel = $this->fees->db()->transaction(function () use ($actor, $site, $order, $account, $box, $cash, $fee, $ours, $service, $agreed): Parcel {
                $before = Parcel::query()->where(['tenant_id' => $site->getKey(), 'order_id' => $order->id])->count();
                $base = Str::limit((string) preg_replace('/[^A-Za-z0-9\-]/', '', (string) $order->order_number), 15, '') ?: 'ORD-'.$order->id;
                $parcel = Parcel::create([
                    'uid' => (string) Str::uuid(), 'tenant_id' => $site->getKey(), 'account_id' => $account->id, 'courier' => $account->courier, 'order_id' => $order->id, 'order_number' => $order->order_number, 'order_placed_at' => $order->created_at,
                    // Couriers refuse a number they have seen, so a second parcel of an order gets one of its own.
                    // All stores share our own account, so there the number says which store's it is.
                    'reference' => $base.($before > 0 ? '-'.($before + 1) : '').($ours ? '-'.Str::upper(Str::random(6)) : ''), 'option' => $service, 'agreed_minor' => $agreed, 'value_minor' => (int) $order->total_minor, 'cod_minor' => $cash,
                    'grams' => $box['grams'], 'length_cm' => $box['length'], 'width_cm' => $box['width'], 'height_cm' => $box['height'], 'city' => $order->shipping_city, 'pincode' => ParcelOrders::pincode($order),
                    'payer_id' => $site->owner_id, 'fee_minor' => $fee[$cash > 0 ? 'cod' : 'prepaid'], 'created_by' => $actor->getKey(), 'next_at' => now()->addMinutes(3),
                ]);
                $this->fees->take($parcel);
                $this->log->add($parcel, ParcelLog::PERSON, 'Sent to '.$account->name, $parcel->grams.' g, '.$parcel->length_cm.' × '.$parcel->width_cm.' × '.$parcel->height_cm.' cm'.($cash > 0 ? ', collect '.Money::format($cash) : ', prepaid').'.', who: $actor->name);
                $parcel->fee_state === Parcel::FEE_PAID && $this->log->add($parcel, ParcelLog::MONEY, 'Fee of '.Money::format($parcel->fee_minor).' taken from the wallet');

                return $parcel;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['order' => 'This order has a parcel already.']);
        }
        $atOnce ? $this->work->run($parcel->id) : BookParcel::dispatch($parcel->id);

        return $parcel->refresh();
    }

    public function cancel(User $actor, Tenant $site, Parcel $parcel): void
    {
        $this->authorize($actor, $site, $parcel);
        // Claimed like a booking, so it can't be booked and cancelled at the same moment.
        $claimed = Parcel::query()->whereKey($parcel->id)->whereIn('state', S::BEFORE_PICKUP)->where(static fn ($q) => $q->whereNull('busy_until')->orWhere('busy_until', '<', now()))->update(['busy_until' => now()->addMinutes(2)]);
        if ($claimed !== 1) {
            throw ValidationException::withMessages(['parcel' => 'It can’t be cancelled any more, or it is being worked on. Refresh it to see where it is.']);
        }
        $parcel->refresh()->load('account');
        if ($parcel->state === S::BOOKED) {
            try {
                CourierCatalog::carrier($parcel->courier)->cancel($parcel->account, $parcel);
            } catch (CourierFailed $e) {
                $said = $this->work->clean($e->getMessage(), $parcel->account);
                $parcel->update(['busy_until' => null, 'next_at' => now()]);
                $this->log->add($parcel, ParcelLog::ASKED, 'Not cancelled', $said, 'bad', $actor->name);
                throw ValidationException::withMessages(['parcel' => $e->why === CourierFailed::UNSURE ? $said.' It may be cancelled. Refresh it in a minute before you try again.' : $said]);
            }
        }
        $parcel->update(['state' => S::CANCELLED, 'live' => null, 'busy_until' => null, 'next_at' => null, 'closed_at' => now(), 'last_error' => null]);
        $this->log->add($parcel, ParcelLog::PERSON, 'Cancelled', null, 'info', $actor->name);
        $this->work->feeBack($parcel);
        $parcel->awb !== null && $this->work->order($parcel);
    }

    /** The refresh button. Asks the courier now, at most once a minute for each parcel. */
    public function refresh(User $actor, Tenant $site, Parcel $parcel): string
    {
        $this->authorize($actor, $site, $parcel);
        if (in_array($parcel->state, [S::QUEUED, S::CHECKING], true)) {
            $this->work->run($parcel->id);

            return $this->said($parcel->refresh());
        }
        if (! $parcel->canBeRefreshed()) {
            return $parcel->isClosed() ? 'This parcel is finished: '.S::label($parcel->state).'.' : 'It is being booked right now.';
        }
        $free = Parcel::query()->whereKey($parcel->id)->where(static fn ($q) => $q->whereNull('asked_at')->orWhere('asked_at', '<=', now()->subMinute()))->update(['asked_at' => now()]);
        if ($free !== 1) {
            return 'We asked less than a minute ago. '.$this->said($parcel);
        }
        $answered = $this->work->ask($parcel->account, collect([$parcel->refresh()]));

        return $answered ? $this->said($parcel->refresh()) : throw ValidationException::withMessages(['parcel' => $parcel->account->refresh()->last_error ?? 'The courier could not be asked. Please try again in some minutes.']);
    }

    private function said(Parcel $parcel): string
    {
        return $parcel->order_number.': '.S::label($parcel->state).($parcel->courier_status ? ' ('.$parcel->courier_status.')' : '').'.';
    }

    /** The seller looked into their courier account: the parcel exists there. */
    public function exists(User $actor, Tenant $site, Parcel $parcel, string $awb): void
    {
        $this->settle($actor, $site, $parcel);
        $this->work->booked($parcel->refresh(), new Booking($awb, trackingUrl: Couriers::trackingUrl($parcel->courier, $awb)), $actor->name);
    }

    /** …or it does not. */
    public function missing(User $actor, Tenant $site, Parcel $parcel): void
    {
        $this->settle($actor, $site, $parcel);
        $this->work->fail($parcel->refresh(), $actor->name.' looked at the courier: there is no parcel.', $actor->name);
    }

    /** The platform owner looked into our own account. Sellers can't: they would decide about our money. */
    public function settleOurs(User $actor, Parcel $parcel, ?string $awb): void
    {
        abort_unless($parcel->isOurs() && $actor->can('manage-billing-catalog'), 404);
        $this->claim($parcel);
        $parcel->refresh();
        $awb === null ? $this->work->fail($parcel, 'We looked it up: there is no such parcel.', $actor->name) : $this->work->booked($parcel, new Booking($awb, $parcel->carrier, $parcel->tracking_url), $actor->name);
    }

    private function settle(User $actor, Tenant $site, Parcel $parcel): void
    {
        $this->authorize($actor, $site, $parcel);
        if ($parcel->isOurs()) {
            throw ValidationException::withMessages(['parcel' => 'We look into this for you.']);
        }
        $this->claim($parcel);
    }

    private function claim(Parcel $parcel): void
    {
        $claimed = Parcel::query()->whereKey($parcel->id)->where('state', S::CHECKING)->where(static fn ($q) => $q->whereNull('busy_until')->orWhere('busy_until', '<', now()))->update(['busy_until' => now()->addMinute()]);
        if ($claimed !== 1) {
            throw ValidationException::withMessages(['parcel' => 'It was settled in the meantime. Have a look at its status.']);
        }
    }

    /** The parcel an order has right now. */
    public static function of(Tenant $site, int $orderId): ?Parcel
    {
        return Parcel::query()->live()->with('account')->where(['tenant_id' => $site->getKey(), 'order_id' => $orderId])->first();
    }

    /** An order whose parcel is under way is not changed by hand around it. */
    public static function underWay(Tenant $site, int $orderId): ?Parcel
    {
        $parcel = self::of($site, $orderId);

        return $parcel === null || $parcel->isClosed() ? null : $parcel;
    }

    private function authorize(User $actor, Tenant $site, ?Parcel $parcel = null): void
    {
        abort_unless($site->site_type === 'ecommerce' && ($parcel === null || $parcel->tenant_id === (string) $site->getKey()), 404);
        Gate::forUser($actor)->authorize('manage', $site);
    }
}
