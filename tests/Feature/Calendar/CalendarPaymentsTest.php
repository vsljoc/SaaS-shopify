<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\SendCalendarBookingNotice;
use App\Mail\CalendarRefundFailedMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\BookingPayment;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Payments\PaidBookings;
use App\Services\Calendar\Webhooks;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class CalendarPaymentsTest extends CalendarTestCase
{
    private const WHSEC = 'whsec_testsecret1234567890';

    private const RZP_SECRET = 'rzp-hook-secret-123';

    /** What the fake provider says about the checkout. */
    private bool $paidAtProvider = false;

    private int $paidAmount = 50000;

    private bool $refundFails = false;

    private bool $providerDown = false;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->feature($this->workspace, PaidBookings::FEATURE);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $this->calls[] = $r;
            $url = $r->url();
            if ($this->providerDown) {
                return Http::response(['error' => ['message' => 'down']], 503);
            }
            // Stripe
            if (str_starts_with($url, 'https://api.stripe.com/v1/checkout/sessions?')) {
                return Http::response(['data' => []]);
            }
            if ($url === 'https://api.stripe.com/v1/checkout/sessions' && $r->method() === 'POST') {
                return Http::response(['id' => 'cs_test_'.count($this->calls), 'url' => 'https://checkout.stripe.com/c/pay/cs_test_'.count($this->calls)]);
            }
            if (preg_match('#^https://api\.stripe\.com/v1/checkout/sessions/(cs_[a-z0-9_]+)$#', $url, $m)) {
                return Http::response(['id' => $m[1], 'payment_status' => $this->paidAtProvider ? 'paid' : 'unpaid', 'payment_intent' => $this->paidAtProvider ? 'pi_test_1' : null, 'amount_total' => $this->paidAmount, 'currency' => 'inr']);
            }
            if ($url === 'https://api.stripe.com/v1/refunds') {
                return $this->refundFails ? Http::response(['error' => ['message' => 'Insufficient balance']], 400) : Http::response(['id' => 're_test_1']);
            }
            // Razorpay
            if (str_starts_with($url, 'https://api.razorpay.com/v1/payment_links?')) {
                return Http::response(['payment_links' => []]);
            }
            if ($url === 'https://api.razorpay.com/v1/payment_links') {
                return Http::response(['id' => 'plink_test_1', 'short_url' => 'https://rzp.io/i/test1']);
            }
            if (str_starts_with($url, 'https://api.razorpay.com/v1/payments/')) {
                return Http::response(['id' => 'rfnd_test_1']);
            }

            return Http::response(['unexpected' => $url], 500);
        });
    }

    private function feature(object $workspace, string $key, bool $on = true): void
    {
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $workspace->id)->value('plan_id');
        DB::table('billing_plan_features')->updateOrInsert(['plan_id' => $plan, 'feature_key' => $key], ['enabled' => $on, 'limit_quantity' => null]);
    }

    private function connect(string $provider = 'stripe'): void
    {
        app(PaidBookings::class)->connect($this->workspace, $this->owner, $provider, $provider === 'stripe'
            ? ['secret_key' => 'sk_test_abcdefghijklmnop', 'webhook_secret' => self::WHSEC]
            : ['key_id' => 'rzp_test_abcdefghij', 'key_secret' => 'rzp-secret-value-123', 'webhook_secret' => self::RZP_SECRET]);
    }

    private function paidType(array $over = []): EventType
    {
        return $this->eventType($over + ['price_minor' => 50000, 'currency' => 'INR']);
    }

    private function hold(EventType $type, string $email = 'ravi@example.test', string $start = self::TUESDAY_0900_IST): BookingAttendee
    {
        return app(BookingService::class)->book($type, null, self::ts($start), 60, $this->person($email), (string) Str::uuid());
    }

    private function stripeEvent(string $sessionId, int $amount = 50000, string $id = 'evt_1', string $type = 'checkout.session.completed', ?string $intent = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode(['id' => $id, 'type' => $type, 'data' => ['object' => [
            'id' => $sessionId, 'payment_status' => 'paid', 'payment_intent' => $intent ?? 'pi_test_1', 'amount_total' => $amount, 'currency' => 'inr',
        ]]]);
        $t = time();

        return $this->call('POST', route('calendar.payments.webhook', $this->workspace->id), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::WHSEC), 'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    // ---- Holding and confirming ---------------------------------------------------------------

    public function test_a_priced_type_never_books_free_without_a_payment_account(): void
    {
        $type = $this->paidType();
        $this->expectException(CalendarException::class);
        $this->hold($type);
    }

    public function test_a_paid_booking_holds_the_time_and_tells_nobody_until_the_provider_confirms(): void
    {
        Queue::fake();
        $this->connect();
        $type = $this->paidType(['slug' => 'paid']);
        $page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $page->eventTypes()->sync([$type->id => ['position' => 0]]);

        $this->get('/book/asha')->assertOk()->assertSee('₹500.00');
        $res = $this->post('/book/asha/paid', ['start' => self::TUESDAY_0900_IST, 'duration' => 60, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid()]);
        $res->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_2');
        $booking = Booking::sole();
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->status);
        $payment = BookingPayment::sole();
        $this->assertSame([50000, 'INR', 'open', 'cs_test_2'], [$payment->amount_minor, $payment->currency, $payment->status, $payment->checkout_ref]);
        $create = collect($this->calls)->first(fn ($c) => $c->url() === 'https://api.stripe.com/v1/checkout/sessions' && $c->method() === 'POST');
        $this->assertSame('50000', (string) $create['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('inr', $create['line_items'][0]['price_data']['currency']);
        $this->assertSame((string) now()->addMinutes(PaidBookings::HOLD_MINUTES)->getTimestamp(), (string) $create['expires_at']);
        $this->assertSame('cal-checkout-'.$payment->id, $create->header('Idempotency-Key')[0]);
        Queue::assertNotPushed(SendCalendarBookingNotice::class);

        // The time is taken while held.
        try {
            $this->hold($type, 'other@example.test');
            $this->fail('Booked a held time');
        } catch (CalendarException $e) {
            $this->assertSame(409, $e->status);
        }

        // Coming back from the payment page confirms nothing.
        $attendee = BookingAttendee::sole();
        $this->get(route('booking.manage', $attendee->manage_key))->assertOk()->assertSee('Finish paying')->assertHeader('Refresh', '8');
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status);
        // Paying again reuses the same checkout.
        $this->post(route('booking.pay', $attendee->manage_key))->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_2');
        $this->assertSame(1, BookingPayment::count());

        // A forged event is refused; the signed one confirms; a repeat does nothing.
        $body = json_encode(['id' => 'evt_x', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_2', 'payment_status' => 'paid', 'payment_intent' => 'pi_x', 'amount_total' => 50000, 'currency' => 'inr']]]);
        $this->call('POST', route('calendar.payments.webhook', $this->workspace->id), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.str_repeat('a', 64)], $body)->assertStatus(400);
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status);

        $this->stripeEvent('cs_test_2')->assertOk();
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);
        $this->assertSame(['paid', 'pi_test_1'], [$payment->fresh()->status, $payment->fresh()->payment_ref]);
        Queue::assertPushed(SendCalendarBookingNotice::class, 2);
        $this->stripeEvent('cs_test_2')->assertOk();
        $this->stripeEvent('cs_test_2', 50000, 'evt_2')->assertOk();
        Queue::assertPushed(SendCalendarBookingNotice::class, 2);
        $this->assertSame(1, $booking->history()->where('action', 'paid')->count());
        $this->get(route('booking.manage', $attendee->manage_key))->assertOk()->assertSee('₹500.00 · Paid')->assertHeaderMissing('Refresh');
    }

    public function test_an_old_signature_is_refused(): void
    {
        $this->connect();
        $body = '{"id":"evt_old","type":"checkout.session.completed","data":{"object":{}}}';
        $t = time() - 600;
        $this->call('POST', route('calendar.payments.webhook', $this->workspace->id), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::WHSEC)], $body)->assertStatus(400);
    }

    public function test_razorpay_payment_links_confirm_by_signed_webhook(): void
    {
        Queue::fake();
        $this->connect('razorpay');
        $attendee = $this->hold($this->paidType(['requires_approval' => true]));
        $this->assertSame('https://rzp.io/i/test1', app(PaidBookings::class)->checkoutUrl($attendee));
        $create = collect($this->calls)->first(fn ($c) => $c->url() === 'https://api.razorpay.com/v1/payment_links');
        $this->assertSame(50000, $create['amount']);
        $this->assertSame('cal-'.BookingPayment::sole()->id, $create['reference_id']);

        $body = json_encode(['event' => 'payment_link.paid', 'payload' => [
            'payment_link' => ['entity' => ['id' => 'plink_test_1', 'status' => 'paid', 'amount' => 50000, 'currency' => 'INR']],
            'payment' => ['entity' => ['id' => 'pay_test_1', 'amount' => 50000, 'currency' => 'INR', 'status' => 'captured']],
        ]]);
        $send = fn (string $sig) => $this->call('POST', route('calendar.payments.webhook', $this->workspace->id), [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'HTTP_X_RAZORPAY_EVENT_ID' => 'ev_1'], $body);
        $send('bad')->assertStatus(400);
        $send(hash_hmac('sha256', $body, self::RZP_SECRET))->assertOk();
        // Paid first, then the host approves.
        $this->assertSame(Booking::PENDING, $attendee->booking->fresh()->status);
        $this->assertSame('pay_test_1', BookingPayment::sole()->payment_ref);
    }

    public function test_a_wrong_amount_is_refunded_not_booked(): void
    {
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->stripeEvent(BookingPayment::sole()->checkout_ref, 100)->assertOk();
        $this->assertSame(Booking::AWAITING_PAYMENT, $attendee->booking->fresh()->status);
        $this->assertSame(BookingPayment::REFUNDED, BookingPayment::sole()->status);
        $this->assertTrue($attendee->booking->history()->where('action', 'payment_mismatch')->exists());
    }

    // ---- Holds running out --------------------------------------------------------------------

    public function test_an_unpaid_hold_is_released_after_asking_the_provider(): void
    {
        Queue::fake();
        $this->connect();
        $type = $this->paidType();
        $attendee = $this->hold($type);
        app(PaidBookings::class)->checkoutUrl($attendee);

        $this->travel(PaidBookings::HOLD_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds')->assertSuccessful();
        $this->assertSame(Booking::AWAITING_PAYMENT, $attendee->booking->fresh()->status, 'Grace period');

        $this->travel(PaidBookings::GRACE_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds')->assertSuccessful();
        $this->assertSame(Booking::EXPIRED, $attendee->booking->fresh()->status);
        $this->assertSame(BookingPayment::EXPIRED, BookingPayment::sole()->status);
        $this->assertTrue(collect($this->calls)->contains(fn ($c) => str_contains($c->url(), '/checkout/sessions/cs_')));
        // The time is free again.
        $this->assertSame(Booking::AWAITING_PAYMENT, $this->hold($type, 'next@example.test')->booking->status);
        Queue::assertNotPushed(SendCalendarBookingNotice::class);
    }

    public function test_a_missed_webhook_is_caught_by_asking_the_provider(): void
    {
        Queue::fake();
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->paidAtProvider = true;
        $this->travel(PaidBookings::HOLD_MINUTES + PaidBookings::GRACE_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds')->assertSuccessful();
        $this->assertSame(Booking::CONFIRMED, $attendee->booking->fresh()->status);
        $this->assertSame('check', $attendee->booking->history()->where('action', 'paid')->first()->details['source']);
    }

    public function test_an_unreachable_provider_keeps_the_hold_a_while_longer(): void
    {
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->providerDown = true;
        $this->travel(PaidBookings::HOLD_MINUTES + PaidBookings::GRACE_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds')->assertSuccessful();
        $this->assertSame(Booking::AWAITING_PAYMENT, $attendee->booking->fresh()->status);
        $this->travel(PaidBookings::UNREACHABLE_MINUTES)->minutes();
        $this->artisan('calendar:payment-holds')->assertSuccessful();
        $this->assertSame(Booking::EXPIRED, $attendee->booking->fresh()->status);
    }

    public function test_a_late_payment_books_a_still_free_time_and_refunds_a_taken_one(): void
    {
        Queue::fake();
        $this->connect();
        $type = $this->paidType();
        $first = $this->hold($type);
        app(PaidBookings::class)->checkoutUrl($first);
        $firstRef = BookingPayment::sole()->checkout_ref;
        $this->travel(PaidBookings::HOLD_MINUTES + PaidBookings::GRACE_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds');
        $this->assertSame(Booking::EXPIRED, $first->booking->fresh()->status);

        // Still free: the late payment books it.
        $this->stripeEvent($firstRef)->assertOk();
        $this->assertSame(Booking::CONFIRMED, $first->booking->fresh()->status);
        $this->assertTrue($first->booking->history()->where('action', 'paid')->first()->details['late']);

        // A second guest's hold runs out and someone else takes the time; their late payment is refunded.
        $start = '2027-01-05T05:30:00Z';
        $second = $this->hold($type, 'b@example.test', $start);
        app(PaidBookings::class)->checkoutUrl($second);
        $secondRef = BookingPayment::query()->where('attendee_id', $second->id)->value('checkout_ref');
        $this->travel(PaidBookings::HOLD_MINUTES + PaidBookings::GRACE_MINUTES + 1)->minutes();
        $this->artisan('calendar:payment-holds');
        $third = $this->hold($type, 'c@example.test', $start);
        $this->assertSame(Booking::AWAITING_PAYMENT, $third->booking->status);
        Queue::fake(); // run the refund below for real
        $this->stripeEvent($secondRef, 50000, 'evt_late', intent: 'pi_test_2')->assertOk();
        $this->assertSame(Booking::EXPIRED, $second->booking->fresh()->status);
        $this->assertSame(BookingPayment::REFUNDING, BookingPayment::query()->where('attendee_id', $second->id)->value('status'));
        $this->assertTrue($second->booking->history()->where('action', 'paid_too_late')->exists());
    }

    public function test_one_provider_payment_never_pays_for_two_bookings(): void
    {
        Queue::fake();
        $this->connect();
        $type = $this->paidType();
        $a = $this->hold($type);
        $b = $this->hold($type, 'b@example.test', '2027-01-05T05:30:00Z');
        app(PaidBookings::class)->checkoutUrl($a);
        app(PaidBookings::class)->checkoutUrl($b);
        [$refA, $refB] = BookingPayment::query()->orderBy('id')->pluck('checkout_ref')->all();
        $this->stripeEvent($refA, 50000, 'evt_a', intent: 'pi_same')->assertOk();
        $this->stripeEvent($refB, 50000, 'evt_b', intent: 'pi_same')->assertOk();
        $this->assertSame(Booking::CONFIRMED, $a->booking->fresh()->status);
        $this->assertSame(Booking::AWAITING_PAYMENT, $b->booking->fresh()->status);
    }

    // ---- Cancelling and refunds ---------------------------------------------------------------

    public function test_cancelling_a_paid_meeting_refunds_it(): void
    {
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->stripeEvent(BookingPayment::sole()->checkout_ref)->assertOk();

        app(BookingService::class)->cancelByHost($attendee->booking->fresh(), $this->owner, 'Sick');
        $payment = BookingPayment::sole();
        $this->assertSame([BookingPayment::REFUNDED, 're_test_1'], [$payment->status, $payment->refund_ref]);
        $refund = collect($this->calls)->first(fn ($c) => $c->url() === 'https://api.stripe.com/v1/refunds');
        $this->assertSame('pi_test_1', $refund['payment_intent']);
        $this->assertSame('cal-refund-'.$payment->id, $refund->header('Idempotency-Key')[0]);
    }

    public function test_a_guest_cancel_follows_the_refund_setting(): void
    {
        $this->connect();
        $attendee = $this->hold($this->paidType(['refund_on_cancel' => false]));
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->stripeEvent(BookingPayment::sole()->checkout_ref)->assertOk();
        app(BookingService::class)->cancelByAttendee($attendee->fresh(), null);
        $this->assertSame(BookingPayment::PAID, BookingPayment::sole()->status);
    }

    public function test_releasing_an_unpaid_hold_closes_its_checkout_and_a_later_payment_is_refunded(): void
    {
        Queue::fake();
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        app(BookingService::class)->cancelByHost($attendee->booking->fresh(), $this->owner, null);
        $this->assertSame(BookingPayment::EXPIRED, BookingPayment::sole()->status);
        Queue::assertNotPushed(SendCalendarBookingNotice::class);
        $this->stripeEvent(BookingPayment::sole()->checkout_ref)->assertOk();
        $this->assertSame(BookingPayment::REFUNDING, BookingPayment::sole()->status);
    }

    public function test_a_refund_that_keeps_failing_alerts_the_owner_and_can_be_retried(): void
    {
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->stripeEvent(BookingPayment::sole()->checkout_ref)->assertOk();
        $this->refundFails = true;
        try {
            app(BookingService::class)->cancelByHost($attendee->booking->fresh(), $this->owner, null);
        } catch (\RuntimeException) {
            // The sync queue runs the job at once; a real queue retries it.
        }
        // The test queue gives up at once; a real one tries 5 times first.
        $payment = BookingPayment::sole();
        $this->assertSame(BookingPayment::REFUND_FAILED, $payment->status);
        $this->assertStringContainsString('Insufficient balance', $payment->refund_error);
        Mail::assertQueued(CalendarRefundFailedMail::class, fn ($m) => $m->hasTo('asha@example.test'));

        $this->refundFails = false;
        $this->actingAs($this->owner)->post(route('calendar.payments.retry-refund', ['payment' => $payment->id, 'workspace' => $this->workspace->id]))->assertRedirect();
        $this->assertSame(BookingPayment::REFUNDED, $payment->fresh()->status);
    }

    // ---- Settings -----------------------------------------------------------------------------

    public function test_the_owner_connects_an_account_and_sets_prices(): void
    {
        $ws = ['workspace' => $this->workspace->id];
        $member = $this->user('Kiran', 'kiran@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($member)->get(route('calendar.payments', $ws))->assertForbidden();

        $this->actingAs($this->owner);
        $this->get(route('calendar.payments', $ws))->assertOk()->assertSee(route('calendar.payments.webhook', $this->workspace->id));
        $this->post(route('calendar.payments.connect', $ws), ['provider' => 'stripe', 'secret_key' => 'nope', 'webhook_secret' => self::WHSEC])->assertSessionHasErrors('secret_key');
        $this->post(route('calendar.payments.connect', $ws), ['provider' => 'stripe', 'secret_key' => 'sk_test_abcdefghijklmnop', 'webhook_secret' => self::WHSEC])->assertRedirect()->assertSessionHasNoErrors();
        $row = DB::table('cal_payment_accounts')->sole();
        $this->assertStringNotContainsString('sk_test_abcdefghijklmnop', $row->credentials);
        $this->assertFalse((bool) $row->live);
        $this->get(route('calendar.payments', $ws))->assertOk()->assertSee('Stripe test mode')->assertDontSee('sk_test_abcdefghijklmnop');

        // Prices on meeting types.
        $type = $this->eventType();
        $form = fn (array $over) => $over + ['workspace' => $this->workspace->id, 'title' => 'Paid call', 'kind' => 'one_on_one', 'durations' => '60',
            'location' => 'custom_url', 'location_details' => 'https://meet.example.test/x', 'min_notice_minutes' => 0, 'max_advance_days' => 60,
            'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 3, 'hosts' => [$this->owner->id], 'is_active' => 1];
        $this->put(route('calendar.event-types.update', ['type' => $type->id] + $ws), $form(['price' => '499.5', 'currency' => 'USD']))->assertSessionHasNoErrors();
        $this->assertSame([49950, 'USD'], [$type->fresh()->price_minor, $type->fresh()->currency]);
        $this->put(route('calendar.event-types.update', ['type' => $type->id] + $ws), $form(['price' => '0.50', 'currency' => 'USD']))->assertSessionHasErrors('price');
        $this->put(route('calendar.event-types.update', ['type' => $type->id] + $ws), $form(['price' => '500', 'kind' => 'group', 'seats' => 5]))->assertSessionHasErrors('price');

        // Switched off: the price stays, but the type takes no bookings.
        $this->patch(route('calendar.payments.toggle', $ws), ['active' => 0])->assertRedirect();
        $this->put(route('calendar.event-types.update', ['type' => $type->id] + $ws), $form(['price' => '600', 'currency' => 'USD']))->assertSessionHasErrors('price');
        try {
            $this->hold($type->fresh());
            $this->fail('Booked while payments are off');
        } catch (CalendarException) {
        }
        $this->put(route('calendar.event-types.update', ['type' => $type->id] + $ws), $form(['price' => '']))->assertSessionHasNoErrors();
        $this->assertNull($type->fresh()->price_minor);
    }

    public function test_revenue_shows_in_insights_and_webhooks_send_booking_paid(): void
    {
        Webhooks::$resolver = fn () => ['93.184.216.34'];
        $this->feature($this->workspace, Webhooks::FEATURE);
        app(Webhooks::class)->addEndpoint($this->workspace, $this->owner, 'https://hooks.example.com/b', ['booking.created', 'booking.paid']);
        $this->connect();
        $attendee = $this->hold($this->paidType());
        app(PaidBookings::class)->checkoutUrl($attendee);
        $this->assertSame(0, DB::table('cal_outgoing_events')->count(), 'No webhook for a hold');
        $this->stripeEvent(BookingPayment::sole()->checkout_ref)->assertOk();
        $this->assertSame(['booking.paid', 'booking.created'], DB::table('cal_outgoing_events')->orderBy('id')->pluck('event')->all());
        Webhooks::$resolver = null;

        $report = app(\App\Services\Calendar\Insights::class)->report($this->workspace->id, '7', 'type');
        $this->assertSame([['currency' => 'INR', 'collected' => 50000, 'refunded' => 0, 'net' => 50000, 'payments' => 1]], $report['totals']['revenue']);
        $this->assertSame(1, $report['totals']['booked']);
        $this->actingAs($this->owner)->get(route('calendar.insights', ['workspace' => $this->workspace->id]))->assertOk()->assertSee('₹500.00');
    }
}
