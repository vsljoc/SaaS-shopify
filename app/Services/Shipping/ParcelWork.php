<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Platform\CourierCatalog;
use App\Services\Shipping\Carriers\Booking;
use App\Services\Shipping\Carriers\Carrier;
use App\Services\Shipping\Carriers\Consignment;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Services\Shipping\Carriers\Tracking;
use App\Shipping\ParcelStates as S;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The work on parcels that talks to couriers: booking, looking up what became of an unclear booking, and following.
 *
 * A booking is one job for one parcel. It is claimed in the database first, so two workers never book the same parcel.
 * When no clear answer comes the parcel is "checking": it is looked up at the courier, and only booked again when the
 * courier surely has nothing. The seller's fee stays taken meanwhile, and goes back the moment it is clear that there is
 * no parcel.
 */
final class ParcelWork
{
    /** Minutes until the next try when the courier is busy. After the last one the booking is given up. */
    private const WAITS = [2, 5, 15, 30, 60];

    /** How often an unclear booking is looked up by itself before a person has to say. */
    private const LOOKS = 5;

    public function __construct(private readonly ParcelOrders $orders, private readonly ParcelLog $log, private readonly ShipFees $fees, private readonly OwnCourier $own) {}

    private function carrier(Parcel $parcel): Carrier
    {
        return CourierCatalog::carrier($parcel->courier);
    }

    /** Books a waiting parcel, or looks up an unclear one. Nothing happens when another run has it. */
    public function run(int $id): void
    {
        $open = static fn (string $state) => Parcel::query()->whereKey($id)->where('state', $state)->where(static fn ($q) => $q->whereNull('busy_until')->orWhere('busy_until', '<', now()));
        $until = now()->addMinutes(4);
        if ($open(S::QUEUED)->update(['state' => S::BOOKING, 'busy_until' => $until, 'tries' => \Illuminate\Support\Facades\DB::raw('tries + 1'), 'updated_at' => now()]) === 1) {
            $this->book(Parcel::query()->with('account')->findOrFail($id));
        } elseif ($open(S::CHECKING)->update(['busy_until' => $until, 'failures' => \Illuminate\Support\Facades\DB::raw('failures + 1'), 'updated_at' => now()]) === 1) {
            $this->look(Parcel::query()->with('account')->findOrFail($id));
        }
    }

    private function book(Parcel $parcel): void
    {
        $account = $parcel->account;
        $c = null;
        try {
            $site = Tenant::query()->findOrFail($parcel->tenant_id);
            $order = $this->orders->read($site, $parcel->order_id)['order'];
            // It waited for a while: the order may have been cancelled or paid since.
            $why = ParcelOrders::problem($order) ?? ($account->removed_at ? 'The courier account was disconnected.' : null);
            if ($why !== null) {
                $this->fail($parcel, $why);

                return;
            }
            $cash = ParcelOrders::cash($order);
            if ($cash !== $parcel->cod_minor || (int) $order->total_minor !== $parcel->value_minor) {
                $parcel->update(['cod_minor' => $cash, 'value_minor' => (int) $order->total_minor]);
            }
            $c = $this->orders->consignment($order, $parcel);
            if ($parcel->isOurs()) {
                // Paid first: the courier bills us, not the seller.
                $this->own->charge($parcel, $c);
                $c = $this->orders->consignment($order, $parcel);
            }
            $booking = $this->carrier($parcel)->book($account, $parcel, $c);
        } catch (CourierFailed $e) {
            $this->handle($parcel, $e, $c);

            return;
        } catch (ValidationException $e) {
            // Not enough in the wallet. The courier was not asked.
            $this->fail($parcel, $e->validator->errors()->first());

            return;
        } catch (Throwable $e) {
            report($e);
            // Our own fault, at a moment nobody knows: look before anything else is done.
            $this->unsure($parcel, 'Something went wrong here while it was being booked.');

            return;
        }
        $this->booked($parcel, $booking);
    }

    private function handle(Parcel $parcel, CourierFailed $e, ?Consignment $c): void
    {
        $said = $parcel->isOurs() && $e->why === CourierFailed::KEYS ? CourierCatalog::OURS_NAME.' can’t be used right now. Please try again later.' : $this->clean($e->getMessage(), $parcel->account, $c);
        if ($e->why === CourierFailed::UNSURE) {
            $this->unsure($parcel, $said);

            return;
        }
        if ($e->why === CourierFailed::KEYS) {
            $this->keysFailed($parcel->account, $said);
        }
        $wait = self::WAITS[$parcel->tries - 1] ?? null;
        if ($e->why !== CourierFailed::LATER || $wait === null) {
            $this->fail($parcel, $said);

            return;
        }
        $parcel->update(['state' => S::QUEUED, 'busy_until' => null, 'next_at' => now()->addSeconds(max($wait * 60, min(3600, $e->retryAfter))), 'last_error' => $said]);
        $this->log->add($parcel, ParcelLog::ASKED, 'Not booked yet, trying again in '.$wait.' minutes', $said, 'warn');
    }

    private function unsure(Parcel $parcel, string $said): void
    {
        $parcel->update(['state' => S::CHECKING, 'busy_until' => null, 'failures' => 0, 'next_at' => now()->addMinutes(2), 'last_error' => $said]);
        $this->log->add($parcel, ParcelLog::ASKED, 'No clear answer: it may be booked', $said.' We look it up before anything is booked again.', 'warn');
    }

    /** What became of a booking without a clear answer? */
    private function look(Parcel $parcel): void
    {
        $carrier = $this->carrier($parcel);
        try {
            $found = $carrier->find($parcel->account, $parcel);
        } catch (Throwable $e) {
            $e instanceof CourierFailed || report($e);
            $more = $parcel->failures < self::LOOKS && ! ($e instanceof CourierFailed && $e->why === CourierFailed::UNSURE && ! $carrier->repeats());
            $parcel->update(['busy_until' => null, 'next_at' => $more ? now()->addMinutes(10) : null, 'last_error' => $e instanceof CourierFailed ? $this->clean($e->getMessage(), $parcel->account) : 'It could not be looked up.']);
            $more || $this->askSeller($parcel);

            return;
        }
        if ($found !== null) {
            $this->booked($parcel, $found);

            return;
        }
        // Their search may be a little behind: believe "nothing there" only when they say it twice.
        if ($parcel->failures < 2) {
            $parcel->update(['busy_until' => null, 'next_at' => now()->addMinutes(5)]);

            return;
        }
        if (! $carrier->repeats()) {
            $parcel->update(['busy_until' => null, 'next_at' => null]);
            $this->askSeller($parcel);

            return;
        }
        $this->log->add($parcel, ParcelLog::ASKED, $parcel->account->label().' does not have it: booking it again', 'With the same number, so there can’t be two.');
        $again = $parcel->tries <= count(self::WAITS);
        $again ? $parcel->update(['state' => S::QUEUED, 'busy_until' => null, 'next_at' => now(), 'failures' => 0]) : $this->fail($parcel, $parcel->account->label().' did not take it after several tries.');
        $again && $this->run($parcel->id);
    }

    private function askSeller(Parcel $parcel): void
    {
        if ($parcel->isOurs()) {
            $this->log->add($parcel, ParcelLog::ASKED, 'We look into it for you', 'You don’t have to do anything. Nothing is booked twice, and your money comes back if there is no parcel.', 'warn');

            return;
        }
        $this->log->add($parcel, ParcelLog::ASKED, 'Please look into your account at '.$parcel->account->label(), 'Search there for '.$parcel->reference.', then say here whether the parcel exists.', 'bad');
    }

    public function booked(Parcel $parcel, Booking $b, ?string $who = null): void
    {
        $parcel->update(['state' => S::BOOKED, 'awb' => $b->awb, 'carrier' => $b->carrier, 'tracking_url' => self::https($b->trackingUrl), 'label_url' => self::https($b->labelUrl), 'refs' => $b->refs + ($parcel->refs ?? []),
            'booked_at' => now(), 'busy_until' => null, 'failures' => 0, 'last_error' => $b->note, 'next_at' => now()->addMinutes(S::every(S::BOOKED)), 'courier_status' => null]);
        $this->log->add($parcel, ParcelLog::ASKED, 'Booked with '.$parcel->courierLabel(), 'Tracking number '.$b->awb.'.'.($b->note ? ' '.$b->note : ''), $b->note ? 'warn' : 'ok', $who);
        $this->order($parcel);
    }

    /** There is no parcel: the order is free again and the fee goes back. */
    public function fail(Parcel $parcel, string $why, ?string $who = null): void
    {
        $parcel->update(['state' => S::FAILED, 'live' => null, 'busy_until' => null, 'next_at' => null, 'closed_at' => now(), 'last_error' => $why]);
        $this->log->add($parcel, ParcelLog::ASKED, 'Not booked', $why, 'bad', $who);
        $this->feeBack($parcel);
    }

    public function feeBack(Parcel $parcel): void
    {
        $back = $this->fees->giveBack($parcel);
        $back > 0 && $this->log->add($parcel, ParcelLog::MONEY, ($parcel->isOurs() ? '' : 'Fee of ').Money::format($back).' returned to the wallet');
    }

    // ---- Following ------------------------------------------------------------------------------------

    /** Asks a courier about the parcels of one account that are due. Returns how many were asked about. */
    public function follow(int $accountId, int $rounds = 4): int
    {
        $account = CourierAccount::query()->find($accountId);
        $asked = 0;
        while ($account !== null && $account->removed_at === null && $rounds-- > 0) {
            $due = $this->due()->where('account_id', $accountId)->orderBy('next_at')->limit(CourierCatalog::carrier($account->courier)->batch() === 1 ? 20 : CourierCatalog::carrier($account->courier)->batch())->get();
            if ($due->isEmpty() || ! $this->ask($account, $due)) {
                break;
            }
            $asked += $due->count();
        }

        return $asked;
    }

    /** Booked parcels whose time has come, and finished ones whose order could not be brought in step. */
    public function due(): \Illuminate\Database\Eloquent\Builder
    {
        return Parcel::query()->whereNotNull('awb')->whereNotNull('booked_at')->where('next_at', '<=', now())->whereNotIn('state', [S::QUEUED, S::BOOKING, S::CHECKING]);
    }

    /** @param Collection<int, Parcel> $parcels of one account; false when the courier did not answer */
    public function ask(CourierAccount $account, Collection $parcels): bool
    {
        // First the next time, so a run that breaks off does not ask about the same ones for ever.
        Parcel::query()->whereKey($parcels->pluck('id'))->update(['asked_at' => now(), 'next_at' => now()->addMinutes(15)]);
        $carrier = CourierCatalog::carrier($account->courier);
        try {
            $news = [];
            foreach ($parcels->chunk($carrier->batch()) as $part) {
                $news += $carrier->track($account, $part->values()->all());
            }
        } catch (CourierFailed $e) {
            $said = $this->clean($e->getMessage(), $account);
            if ($e->why === CourierFailed::KEYS) {
                $this->keysFailed($account, $said);
                Parcel::query()->whereKey($parcels->pluck('id'))->update(['next_at' => now()->addHours(6)]);
            } else {
                $account->update(['last_error' => $said]);
            }
            $parcels->each(fn (Parcel $p) => $p->failures === 0 ? $this->log->add($p, ParcelLog::ASKED, 'The courier could not be asked', $said, 'warn') : null);
            Parcel::query()->whereKey($parcels->pluck('id'))->increment('failures');

            return false;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $account->status === CourierAccount::ACTIVE && $account->last_error !== null && $account->update(['last_error' => null]);
        foreach ($parcels as $parcel) {
            $this->apply($parcel, $news[(string) $parcel->awb] ?? null);
        }

        return true;
    }

    private function apply(Parcel $parcel, ?Tracking $news): void
    {
        if ($news === null) {
            // New parcels often take some hours to show there.
            $parcel->update(['failures' => $parcel->failures + 1, 'next_at' => $parcel->isClosed() ? null : now()->addMinutes(S::every($parcel->state)), 'courier_status' => $parcel->courier_status ?? 'No news at the courier yet']);

            return;
        }
        $this->log->scans($parcel, $news->scans);
        $before = $parcel->state;
        $state = $parcel->isClosed() || $news->state === null ? $before : $news->state;
        // Before pickup it is still "booked" there; that is no step back for one that is moving.
        if ($state === S::BOOKED && $before !== S::BOOKED) {
            $state = $before;
        }
        $closed = in_array($state, S::CLOSED, true);
        $parcel->fill(['state' => $state, 'courier_status' => $news->words !== '' ? \Illuminate\Support\Str::limit($news->words, 115) : $parcel->courier_status, 'failures' => 0, 'last_error' => null,
            'expected_on' => $news->expectedOn?->toDateString() ?? $parcel->expected_on, 'tracking_url' => $parcel->tracking_url ?? self::https($news->url),
            'next_at' => $closed ? null : now()->addMinutes(S::every($state)), 'closed_at' => $closed ? ($parcel->closed_at ?? now()) : null, 'live' => in_array($state, [S::CANCELLED, S::LOST], true) ? null : $parcel->live])->save();
        if ($state !== $before) {
            $this->log->add($parcel, ParcelLog::ASKED, 'Now: '.S::label($state), $news->words, in_array($state, [S::UNDELIVERED, S::RETURNING, S::RETURNED, S::LOST], true) ? 'warn' : 'ok');
            if (in_array($state, [S::DELIVERED, S::RETURNED, S::LOST], true)) {
                \App\Services\Push\Alerts::site((string) $parcel->tenant_id, 'parcels', 'Parcel '.mb_strtolower(S::label($state)).': '.$parcel->reference, $parcel->courierLabel().($news->words !== '' ? ': '.$news->words : ''),
                    \App\Services\Push\Alerts::path('admin.parcels.show', ['tenantId' => $parcel->tenant_id, 'parcel' => $parcel->id]), 'parcel-'.$parcel->id);
            }
            $state === S::CANCELLED && $before === S::BOOKED && $this->feeBack($parcel);
            // What can't be settled now is done by the next run of parcels:follow.
            $closed && $parcel->isOurs() && rescue(fn () => $this->own->settle($parcel));
        }
        $this->order($parcel);
    }

    /** The order follows. When its store can't be reached right now, this is done again with the next look. */
    public function order(Parcel $parcel): void
    {
        try {
            $this->orders->follow($parcel);
        } catch (Throwable $e) {
            report($e);
            $parcel->update(['next_at' => now()->addMinutes(30)]);
        }
    }

    public function keysFailed(CourierAccount $account, string $said): void
    {
        if ($account->isOurs()) {
            return; // no fault of this store, and the platform owner is told (OwnCourier::trouble)
        }
        $account->update(['status' => CourierAccount::PROBLEM, 'last_error' => $said, 'access_token' => null]);
    }

    /** Bookings whose worker stopped in the middle: nobody knows whether the courier got them. */
    public function sweep(): int
    {
        $stuck = Parcel::query()->where('state', S::BOOKING)->where('busy_until', '<', now())->get();
        $stuck->each(fn (Parcel $p) => $this->unsure($p, 'The booking was interrupted.'));

        return $stuck->count();
    }

    /** Couriers repeat what they were sent. Nothing about the buyer and no key may end up in a log. */
    public function clean(string $said, CourierAccount $account, ?Consignment $c = null): string
    {
        $private = array_filter([...array_values($account->credentials ?? []), ...($account->isOurs() ? $this->own->secrets() : []), (string) $account->access_token, ...($c === null ? [] : [$c->phone, $c->email, $c->address, $c->name])], static fn ($v): bool => is_string($v) && mb_strlen($v) > 3);

        $said = str_ireplace(array_values($private), '•••', $said);

        return \Illuminate\Support\Str::limit($account->isOurs() ? CourierCatalog::veil($said) : $said, 290);
    }

    private static function https(?string $url): ?string
    {
        return $url !== null && strlen($url) <= 500 && preg_match('#^https://[^\s"<>]+$#i', $url) === 1 ? $url : null;
    }
}
