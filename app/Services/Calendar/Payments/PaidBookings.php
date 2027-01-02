<?php

declare(strict_types=1);

namespace App\Services\Calendar\Payments;

use App\Jobs\RefundCalendarPayment;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingHistory;
use App\Models\Calendar\BookingPayment;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\ToolSwitches;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Paid bookings on the workspace's own Stripe or Razorpay account.
 *
 * A paid booking holds the time while the guest pays on the provider's page. It is confirmed only when the
 * provider says the money arrived: a signed webhook, or our own server asking the provider before a hold
 * runs out. Coming back from the payment page never confirms anything. Each provider payment is used once.
 * A payment that arrives after the time is gone is refunded in full.
 */
final class PaidBookings
{
    public const FEATURE = 'calendar.payments';

    public const PROVIDERS = ['stripe' => 'Stripe', 'razorpay' => 'Razorpay'];

    /** How long the guest has to pay. Stripe needs at least 30 minutes on a checkout. */
    public const HOLD_MINUTES = 31;

    /** Extra time after the checkout closes before the hold is let go (a webhook may be on its way). */
    public const GRACE_MINUTES = 2;

    /** If the provider cannot be asked, hold this much longer before letting go. */
    public const UNREACHABLE_MINUTES = 30;

    public function __construct(private readonly AiPlans $plans) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public static function provider(string $name): PaymentProvider
    {
        return match ($name) {
            'stripe' => app(StripeProvider::class),
            'razorpay' => app(RazorpayProvider::class),
        };
    }

    // ---- Account ------------------------------------------------------------------------------

    public function enabled(string $workspace): bool
    {
        return app(ToolSwitches::class)->on('calendar.payments') && $this->plans->limit($workspace, self::FEATURE) > 0;
    }

    public function account(string $workspace): ?object
    {
        return $this->db()->table('cal_payment_accounts')->where('workspace_id', $workspace)->first();
    }

    /** Ready to take new payments: in the plan, connected and switched on. */
    public function ready(string $workspace): bool
    {
        $a = $this->account($workspace);

        return $a && $a->active && $this->enabled($workspace);
    }

    public function credentials(object $account): array
    {
        return json_decode(Crypt::decryptString($account->credentials), true, 512, JSON_THROW_ON_ERROR);
    }

    public function connect(object $workspace, User $user, string $provider, array $input): void
    {
        if (! isset(self::PROVIDERS[$provider])) {
            throw ValidationException::withMessages(['provider' => 'Choose Stripe or Razorpay.']);
        }
        $p = self::provider($provider);
        $credentials = array_map(fn ($v) => trim((string) $v), array_intersect_key($input, $p->fields()));
        $label = $p->verify($credentials);
        $existing = $this->account($workspace->id);
        if ($existing && $existing->provider !== $provider && $this->busy($existing->id)) {
            throw ValidationException::withMessages(['provider' => 'Payments are still open or being refunded on the current account. Switch providers when they have finished.']);
        }
        $values = ['provider' => $provider, 'credentials' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            'live' => $p->isLive($credentials), 'account_label' => $label, 'active' => true, 'updated_at' => now()];
        if ($existing) {
            $this->db()->table('cal_payment_accounts')->where('id', $existing->id)->update($values);
        } else {
            $this->db()->table('cal_payment_accounts')->insert($values + ['id' => (string) Str::uuid(), 'workspace_id' => $workspace->id, 'created_by' => $user->id, 'created_at' => now()]);
        }
    }

    public function setActive(object $workspace, bool $on): void
    {
        $this->db()->table('cal_payment_accounts')->where('workspace_id', $workspace->id)->update(['active' => $on, 'updated_at' => now()]);
    }

    /** Payments that still need this account's keys: open checkouts and refunds in progress. */
    public function busy(string $accountId): bool
    {
        return $this->db()->table('cal_booking_payments')->where('account_id', $accountId)->whereIn('status', [BookingPayment::OPEN, BookingPayment::REFUNDING])->exists();
    }

    /** Upcoming paid meetings are refunded through this account when they are cancelled. */
    public function needed(string $accountId): bool
    {
        return $this->busy($accountId) || $this->db()->table('cal_booking_payments')->join('cal_bookings', 'cal_bookings.id', '=', 'cal_booking_payments.booking_id')
            ->where('cal_booking_payments.account_id', $accountId)->where('cal_booking_payments.status', BookingPayment::PAID)
            ->whereIn('cal_bookings.status', Booking::BLOCKING)->where('cal_bookings.ends_at', '>', now())->exists();
    }

    public function remove(object $workspace): void
    {
        $a = $this->account($workspace->id);
        if (! $a) {
            return;
        }
        if ($this->needed($a->id)) {
            throw ValidationException::withMessages(['provider' => 'Upcoming paid meetings still need this account for refunds if they are cancelled. Switch payments off instead.']);
        }
        $this->db()->table('cal_payment_accounts')->where('id', $a->id)->delete();
    }

    // ---- Checkout -----------------------------------------------------------------------------

    /**
     * The provider's payment page for a held booking. Reuses an open checkout, so a repeated request never
     * makes a second one. Throws CalendarException when the hold has run out or the provider fails.
     */
    public function checkoutUrl(BookingAttendee $attendee): string
    {
        $booking = $attendee->booking()->with('eventType')->firstOrFail();
        if ($booking->status !== Booking::AWAITING_PAYMENT) {
            throw new CalendarException('This booking is not waiting for payment.', 409);
        }
        $open = BookingPayment::query()->where(['booking_id' => $booking->id, 'attendee_id' => $attendee->id, 'status' => BookingPayment::OPEN])->latest('id')->first();
        if ($open?->checkout_url && $open->expires_at->isFuture()) {
            return $open->checkout_url;
        }
        // A meeting type from a workspace that had its own payment account goes on paying into that one.
        $own = $booking->eventType?->payment_account_id;
        $account = $own ? $this->db()->table('cal_payment_accounts')->where('id', $own)->first() : $this->account($booking->workspace_id);
        if (! $account || ! $account->active) {
            throw new CalendarException('This meeting cannot take payments right now. Please try again later.', 409);
        }
        $type = $booking->eventType;
        $payment = $open ?? BookingPayment::create([
            'workspace_id' => $booking->workspace_id, 'booking_id' => $booking->id, 'attendee_id' => $attendee->id,
            'account_id' => $account->id, 'provider' => $account->provider, 'amount_minor' => $type->price_minor, 'currency' => $type->currency,
            'status' => BookingPayment::OPEN, 'expires_at' => now()->addMinutes(self::HOLD_MINUTES),
        ]);
        try {
            $made = self::provider($account->provider)->createCheckout($this->credentials($account), $payment, [
                'booking_uid' => $booking->uid, 'title' => $booking->title, 'name' => $attendee->name, 'email' => $attendee->email,
                'when' => $booking->starts_at->setTimezone($attendee->timezone)->format('l j F Y, H:i').' ('.$attendee->timezone.')',
                'return_url' => \App\Services\Calendar\OwnAddress::link($attendee->booking->page, 'booking.manage', $attendee->manage_key),
            ]);
        } catch (\Throwable $e) {
            report($e);
            throw new CalendarException('The payment page could not be opened. Please try again in a moment.', 503);
        }
        $payment->update(['checkout_ref' => $made['ref'], 'checkout_url' => $made['url']]);

        return $made['url'];
    }

    // ---- Provider events ----------------------------------------------------------------------

    /** A webhook call. Returns the HTTP status to answer with. */
    public function webhook(string $workspace, string $body, array $headers): int
    {
        // The provider still calls the address it was given before the workspace became part of an account.
        $account = $this->account($workspace) ?? $this->account(app(\App\Services\Accounts::class)->current($workspace));
        if (! $account) {
            return 404;
        }
        try {
            $event = self::provider($account->provider)->readWebhook($this->credentials($account), $body, $headers);
        } catch (PaymentSignatureException) {
            return 400;
        }
        $this->db()->transaction(function () use ($account, $event) {
            $new = $this->db()->table('cal_payment_events')->insertOrIgnore([
                'account_id' => $account->id, 'event_id' => mb_substr($event['event_id'], 0, 120), 'type' => mb_substr($event['type'], 0, 80), 'created_at' => now(),
            ]);
            $this->db()->table('cal_payment_accounts')->where('id', $account->id)->update(['last_event_at' => now()]);
            if ($new && $event['paid']) {
                $this->settle($account, $event['paid'], 'webhook');
            }
        });

        return 200;
    }

    /**
     * Money arrived for a checkout. Confirms the booking, brings back a hold that just ran out if the time is
     * still free, or refunds. Safe to call twice for the same payment.
     */
    public function settle(object $account, array $paid, string $source): void
    {
        $this->db()->transaction(function () use ($account, $paid, $source) {
            $peek = BookingPayment::query()->where(['account_id' => $account->id, 'checkout_ref' => $paid['checkout_ref']])->first();
            if (! $peek) {
                return; // Not one of ours (another app on the same provider account).
            }
            $booking = Booking::query()->find($peek->booking_id);
            if (! $booking) {
                return;
            }
            // Same order as every other booking change: the host first, then the booking.
            app(BookingService::class)->lockHostFor($booking);
            $booking = Booking::query()->lockForUpdate()->find($booking->id);
            $payment = BookingPayment::query()->lockForUpdate()->find($peek->id);
            if (in_array($payment->status, BookingPayment::COLLECTED, true)) {
                return;
            }
            // One provider payment counts once, for one checkout. Anything else is not trusted.
            if (BookingPayment::query()->where('payment_ref', $paid['payment_ref'])->where('id', '!=', $payment->id)->exists()) {
                report(new \RuntimeException('Calendar payment '.$paid['payment_ref'].' was reported for a second checkout.'));

                return;
            }
            $payment->update(['status' => BookingPayment::PAID, 'payment_ref' => $paid['payment_ref'], 'paid_at' => now()]);
            $details = ['amount' => $payment->amount_minor, 'currency' => $payment->currency, 'provider' => $payment->provider, 'source' => $source];

            if ($paid['amount'] !== $payment->amount_minor || strtoupper($paid['currency']) !== $payment->currency) {
                $this->history($booking, 'payment_mismatch', $details + ['received' => $paid['amount'].' '.$paid['currency']]);
                $this->queueRefund($payment);

                return;
            }
            $attendee = BookingAttendee::query()->find($payment->attendee_id);
            $usable = $attendee && $attendee->status === BookingAttendee::CONFIRMED && $booking->ends_at->isFuture();
            if ($usable && $booking->status === Booking::AWAITING_PAYMENT) {
                app(BookingService::class)->markPaid($booking, $attendee, $details);

                return;
            }
            if ($usable && $booking->status === Booking::EXPIRED && $booking->starts_at->isFuture() && ! $this->timeTaken($booking)) {
                app(BookingService::class)->markPaid($booking, $attendee, $details + ['late' => true]);

                return;
            }
            $this->history($booking, 'paid_too_late', $details);
            $this->queueRefund($payment);
        });
    }

    /** Someone else now holds the host's time (checked under the host lock). */
    private function timeTaken(Booking $booking): bool
    {
        return Booking::query()->where('host_id', $booking->host_id)->where('id', '!=', $booking->id)->whereIn('status', Booking::BLOCKING)
            ->where('starts_at', '<', $booking->ends_at)->where('ends_at', '>', $booking->starts_at)->exists();
    }

    // ---- Holds --------------------------------------------------------------------------------

    /** Runs every minute: asks the provider about holds that ran out, then confirms or lets them go. */
    public function expireHolds(): int
    {
        $done = 0;
        $due = BookingPayment::query()->where('status', BookingPayment::OPEN)->where('expires_at', '<', now()->subMinutes(self::GRACE_MINUTES))->orderBy('expires_at')->limit(200)->get();
        foreach ($due as $payment) {
            $account = $this->db()->table('cal_payment_accounts')->where('id', $payment->account_id)->first();
            if ($account && $payment->checkout_ref) {
                try {
                    $paid = self::provider($account->provider)->paidStatus($this->credentials($account), $payment);
                    if ($paid) {
                        $this->settle($account, $paid, 'check');
                        $done++;

                        continue;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    if ($payment->expires_at->isAfter(now()->subMinutes(self::UNREACHABLE_MINUTES))) {
                        continue; // Ask again next minute.
                    }
                }
            }
            $this->letGo($payment->booking_id, $payment->id);
            $done++;
        }
        // A hold whose checkout never opened (the provider failed before answering).
        $stuck = Booking::query()->where('status', Booking::AWAITING_PAYMENT)->where('created_at', '<', now()->subMinutes(self::HOLD_MINUTES + self::GRACE_MINUTES))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', BookingPayment::OPEN))->limit(200)->pluck('id');
        foreach ($stuck as $id) {
            $this->letGo($id, null);
            $done++;
        }

        return $done;
    }

    private function letGo(int $bookingId, ?int $paymentId): void
    {
        $this->db()->transaction(function () use ($bookingId, $paymentId) {
            $booking = Booking::query()->lockForUpdate()->find($bookingId);
            if ($paymentId) {
                $p = BookingPayment::query()->lockForUpdate()->find($paymentId);
                if (! $p || $p->status !== BookingPayment::OPEN) {
                    return;
                }
                $p->update(['status' => BookingPayment::EXPIRED]);
            }
            if ($booking && $booking->status === Booking::AWAITING_PAYMENT) {
                app(BookingService::class)->expireHold($booking);
            }
        });
    }

    // ---- Refunds ------------------------------------------------------------------------------

    /**
     * Inside a cancel or decline: refund what this booking (or one attendee) paid, and close unpaid checkouts.
     * A late payment for a closed checkout is refunded when it arrives.
     */
    public function onCancel(Booking $booking, ?int $attendeeId, bool $refund): void
    {
        $payments = BookingPayment::query()->where('booking_id', $booking->id)->when($attendeeId, fn ($q) => $q->where('attendee_id', $attendeeId))->lockForUpdate()->get();
        foreach ($payments as $p) {
            if ($p->status === BookingPayment::OPEN) {
                $p->update(['status' => BookingPayment::EXPIRED]);
            } elseif ($p->status === BookingPayment::PAID && $refund) {
                $this->queueRefund($p);
            }
        }
    }

    private function queueRefund(BookingPayment $payment): void
    {
        $payment->update(['status' => BookingPayment::REFUNDING, 'refund_error' => null]);
        RefundCalendarPayment::dispatch($payment->id)->afterCommit();
    }

    /** Runs in the refund job. Throws to retry. */
    public function refund(int $paymentId): void
    {
        $payment = BookingPayment::query()->find($paymentId);
        if (! $payment || $payment->status !== BookingPayment::REFUNDING) {
            return;
        }
        $account = $this->db()->table('cal_payment_accounts')->where('id', $payment->account_id)->first();
        if (! $account) {
            $this->refundFailed($payment, 'The payment account was removed. Refund this payment in your provider\'s dashboard.');

            return;
        }
        $ref = self::provider($account->provider)->refund($this->credentials($account), $payment);
        $this->db()->transaction(function () use ($payment, $ref) {
            $p = BookingPayment::query()->lockForUpdate()->find($payment->id);
            if ($p->status !== BookingPayment::REFUNDING) {
                return;
            }
            $p->update(['status' => BookingPayment::REFUNDED, 'refund_ref' => $ref, 'refunded_at' => now(), 'refund_error' => null]);
            $this->history($p->booking, 'refunded', ['amount' => $p->amount_minor, 'currency' => $p->currency]);
        });
    }

    public function refundFailed(BookingPayment $payment, string $error): void
    {
        $payment->refresh();
        if ($payment->status !== BookingPayment::REFUNDING) {
            return;
        }
        $payment->update(['status' => BookingPayment::REFUND_FAILED, 'refund_error' => Str::limit($error, 290)]);
        $this->history($payment->booking, 'refund_failed', ['amount' => $payment->amount_minor, 'currency' => $payment->currency]);
        $workspace = $this->db()->table('workspaces')->where('id', $payment->workspace_id)->first();
        $owner = $workspace ? User::on(config('tenancy.database.central_connection'))->find($workspace->owner_id) : null;
        if ($owner) {
            \Illuminate\Support\Facades\Mail::to($owner->email)->queue(new \App\Mail\CalendarRefundFailedMail($payment->amount(), $payment->booking->title, route('calendar.bookings.show', ['booking' => $payment->booking_id, 'workspace' => $payment->workspace_id])));
        }
    }

    /** Owners can retry a failed refund once they have fixed the cause. */
    public function retryRefund(BookingPayment $payment): void
    {
        $this->db()->transaction(function () use ($payment) {
            $p = BookingPayment::query()->lockForUpdate()->find($payment->id);
            if ($p->status === BookingPayment::REFUND_FAILED) {
                $this->queueRefund($p);
            }
        });
    }

    private function history(Booking $booking, string $action, array $details): void
    {
        BookingHistory::create(['booking_id' => $booking->id, 'action' => $action, 'actor' => 'payments', 'details' => $details]);
    }

    // ---- Reporting ----------------------------------------------------------------------------

    /** Money collected and refunded per currency, by when it was paid. */
    public function revenue(string $workspace, ?\DateTimeInterface $since, ?int $onlyHost = null): array
    {
        $rows = $this->db()->table('cal_booking_payments as p')->join('cal_bookings as b', 'b.id', '=', 'p.booking_id')
            ->where('p.workspace_id', $workspace)->whereIn('p.status', BookingPayment::COLLECTED)
            ->when($since, fn ($q) => $q->where('p.paid_at', '>=', $since))->when($onlyHost, fn ($q) => $q->where('b.host_id', $onlyHost))
            ->selectRaw("p.currency, SUM(p.amount_minor) as collected, SUM(CASE WHEN p.status = 'refunded' THEN p.amount_minor ELSE 0 END) as refunded, COUNT(*) as n")
            ->groupBy('p.currency')->orderBy('p.currency')->get();

        return $rows->map(fn ($r) => ['currency' => $r->currency, 'collected' => (int) $r->collected, 'refunded' => (int) $r->refunded,
            'net' => (int) $r->collected - (int) $r->refunded, 'payments' => (int) $r->n])->all();
    }
}
