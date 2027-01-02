<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Shipping\ParcelEvent;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Services\Shipping\ParcelLog;
use App\Services\Shipping\ParcelWork;
use App\Services\Shipping\ShipFees;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** Sending orders with a seller's own courier: money, bookings that go wrong, news, logs, and who may see what. */
final class ParcelsTest extends TestCase
{
    use MakesStores;

    private Tenant $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
        $this->site = $this->site('varnam-parcels');
    }

    /** @param array<string, mixed> $answers */
    private function courier(array $answers): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers + [
            '*/c/api/pin-codes/json/*' => Http::response(['delivery_codes' => [['postal_code' => ['pin' => 411001, 'cod' => 'Y', 'pre_paid' => 'Y']]]]),
            '*/waybill/api/fetch/json/*' => fn () => Http::response('"59012345678'.random_int(10, 99).'"'),
            '*/api/cmu/create.json' => fn (Request $r) => Http::response(['packages' => [['status' => 'Success', 'waybill' => json_decode(rawurldecode(substr($r->body(), 17)), true)['shipments'][0]['waybill']]]]),
            '*/api/p/edit' => Http::response(['status' => true]),
        ]);
    }

    private function news(Parcel $p, string $status, string $type, string $at = '2027-01-02T10:00:00'): array
    {
        return ['*/api/v1/packages/json/*' => Http::response(['ShipmentData' => [['Shipment' => ['AWB' => $p->awb, 'ReferenceNo' => $p->reference, 'Status' => ['Status' => $status, 'StatusType' => $type], 'Scans' => [['ScanDetail' => ['ScanDateTime' => $at, 'Scan' => $status, 'ScannedLocation' => 'Pune_Hub']]]]]]])];
    }

    private function account(array $more = []): CourierAccount
    {
        return CourierAccount::create($more + ['tenant_id' => $this->site->id, 'courier' => 'delhivery', 'name' => 'Delhivery', 'hook_key' => bin2hex(random_bytes(20)), 'credentials' => ['token' => 'tok-very-secret', 'client' => 'VARNAM'],
            'settings' => ['mode' => 'live', 'place' => 'Main', 'box' => ['length' => 20, 'width' => 15, 'height' => 10], 'pickup' => ['name' => 'Asha', 'phone' => '9876543210', 'address' => '12 MG Road, Camp', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001', 'email' => '']]]);
    }

    private function order(array $more = []): Order
    {
        return $this->in($this->site, function () use ($more): Order {
            $n = 'ORD-'.strtoupper(bin2hex(random_bytes(3)));
            $order = new Order;
            $buyer = \App\Models\Tenant\Customer::query()->firstOr(fn () => \App\Models\Tenant\Customer::create(['name' => 'Priya Nair', 'email' => 'priya@example.com', 'password' => 'correct-horse-9']));
            $order->forceFill($more + ['customer_id' => $buyer->id, 'order_number' => $n, 'status' => 'confirmed', 'payment_status' => 'unpaid', 'payment_method' => 'cod', 'subtotal_minor' => 185000, 'total_minor' => 185000, 'currency' => 'INR',
                'shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98201 44617', 'shipping_address' => 'Flat 3B, 14 Lane 6', 'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001', 'shipping_country' => 'IN'])->save();
            $order->items()->forceCreate(['order_id' => $order->id, 'product_name' => 'Chanderi saree', 'quantity' => 1, 'unit_price_minor' => 185000, 'line_total_minor' => 185000]);

            return $order;
        });
    }

    private function wallet(int $minor): void
    {
        app(\App\Services\WalletService::class)->account($this->owner);
        DB::table('wallet_accounts')->where('user_id', $this->owner->id)->update(['balance_minor' => $minor]);
    }

    private function balance(): int
    {
        return (int) DB::table('wallet_accounts')->where('user_id', $this->owner->id)->value('balance_minor');
    }

    private function send(Order $order, CourierAccount $account, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->post($this->tool($this->site, '/orders/'.$order->id.'/send'), $more + ['account' => $account->id, 'grams' => 750, 'length' => 30, 'width' => 20, 'height' => 5]);
    }

    private function step(Order $order): string
    {
        return $this->in($this->site, fn (): string => Order::query()->findOrFail($order->id)->status);
    }

    public function test_a_courier_is_connected_with_keys_that_work_and_they_are_never_shown(): void
    {
        $this->courier(['*/c/api/pin-codes/json/*' => Http::sequence()->push([], 401)->push(['delivery_codes' => []])]);
        $given = ['keys' => ['token' => 'tok-very-secret', 'client' => 'VARNAM'], 'place' => 'Main', 'mode' => 'live', 'service' => 'Surface', 'box' => ['length' => 20, 'width' => 15, 'height' => 10],
            'pickup' => ['name' => 'Asha', 'phone' => '+91 98765 43210', 'address' => '12 MG Road, Camp', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001']];
        $this->get($this->tool($this->site, '/couriers'))->assertOk()->assertSee('Delhivery')->assertDontSee('Blue Dart');
        $this->get($this->tool($this->site, '/couriers/connect/delhivery'))->assertOk();
        $this->get($this->tool($this->site, '/couriers/connect/dtdc'))->assertNotFound();
        $this->post($this->tool($this->site, '/couriers/connect/delhivery'), $given)->assertSessionHasErrors('keys.token');
        $this->assertSame(0, CourierAccount::query()->count());
        $this->post($this->tool($this->site, '/couriers/connect/delhivery'), $given)->assertSessionHasNoErrors()->assertRedirect();
        $account = CourierAccount::query()->sole();
        $this->assertStringNotContainsString('tok-very-secret', (string) DB::table('ship_accounts')->value('credentials'));
        $this->get($this->tool($this->site, '/couriers/'.$account->id))->assertOk()->assertDontSee('tok-very-secret')->assertSee('VARNAM');
        // An empty secret keeps the one that is there.
        $this->courier([]);
        $this->put($this->tool($this->site, '/couriers/'.$account->id), ['name' => 'Main account', 'keys' => ['token' => '', 'client' => 'VARNAM']] + $given)->assertSessionHasNoErrors();
        $this->assertSame(['tok-very-secret', 'Main account'], [$account->refresh()->key('token'), $account->name]);
    }

    public function test_sending_takes_the_fee_books_and_the_order_follows_the_parcel(): void
    {
        $this->courier([]);
        app(ShipFees::class)->saveStandard(500, 900, $this->owner->id);
        $this->wallet(2000);
        $account = $this->account();
        $order = $this->order();
        $this->get($this->tool($this->site, '/orders/'.$order->id.'/send'))->assertOk()->assertSee('₹9');
        $this->send($order, $account)->assertSessionHasNoErrors();
        $p = Parcel::query()->sole();
        $this->assertSame([S::BOOKED, 185000, 900, 'paid', $order->order_number], [$p->state, $p->cod_minor, $p->fee_minor, $p->fee_state, $p->reference]);
        $this->assertSame([1100, 'processing'], [$this->balance(), $this->step($order)]);
        $this->assertSame($p->awb, $this->in($this->site, fn () => Order::query()->find($order->id)->tracking_number));
        // A second press makes no second parcel and takes no second fee.
        $this->send($order, $account)->assertSessionHasErrors('order');
        $this->assertSame([1, 1100], [Parcel::query()->count(), $this->balance()]);
        // While it is under way, the order is not cancelled around it.
        $this->patch($this->tool($this->site, '/orders/'.$order->id.'/status'), ['status' => 'cancelled'])->assertSessionHasErrors('status');

        $this->courier($this->news($p, 'In Transit', 'UD'));
        $url = $this->tool($this->site, '/parcels/'.$p->uid);
        $this->post($url.'/refresh')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([S::IN_TRANSIT, 'shipped'], [$p->refresh()->state, $this->step($order)]);
        $this->assertSame(1, ParcelEvent::query()->where('kind', ParcelLog::COURIER)->count());
        // Within a minute nothing is asked again; the same scan is never written twice.
        $this->post($url.'/refresh');
        Http::assertSentCount(1);
        $p->update(['asked_at' => now()->subMinutes(2)]);
        $this->post($url.'/refresh');
        $this->assertSame(1, ParcelEvent::query()->where('kind', ParcelLog::COURIER)->count());
        $this->get($url)->assertOk()->assertSee('Pune_Hub')->assertSee('In Transit');
        $this->get($this->tool($this->site, '/orders/'.$order->id))->assertOk()->assertSee($p->awb)->assertSee('Refresh');
        $this->get($url.'/label')->assertOk()->assertSee('<svg', false)->assertSee('COD: collect');

        $this->courier($this->news($p, 'Delivered', 'DL', '2027-01-02T12:00:00'));
        $this->post(route('parcels.webhook', $account->hook_key), ['Shipment' => ['AWB' => $p->awb, 'Status' => ['Status' => 'anything']]])->assertOk();
        $this->assertSame([S::DELIVERED, 'delivered', 1100], [$p->refresh()->state, $this->step($order), $this->balance()]);
        $this->post('/webhooks/parcels/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_money_never_goes_below_what_was_granted_and_comes_back(): void
    {
        $this->courier([]);
        app(ShipFees::class)->saveStandard(1000, 1000, $this->owner->id);
        $this->wallet(1000);
        $account = $this->account();
        $this->send($first = $this->order(), $account)->assertSessionHasNoErrors();
        $this->send($second = $this->order(), $account)->assertSessionHasErrors('wallet');
        $this->assertSame([1, 0], [Parcel::query()->count(), $this->balance()], 'nothing is made without its fee');
        app(ShipFees::class)->saveFor($this->owner->id, ['prepaid_minor' => null, 'cod_minor' => 400, 'credit_minor' => 500, 'blocked' => false, 'note' => null], $this->owner->id);
        $this->send($second, $account)->assertSessionHasNoErrors();
        $this->assertSame(-400, $this->balance());
        $this->send($this->order(), $account)->assertSessionHasErrors('wallet');
        $this->assertSame(-400, $this->balance());

        $p = Parcel::query()->where('order_id', $first->id)->sole();
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/cancel'))->assertSessionHasNoErrors();
        $this->assertSame([S::CANCELLED, 600, 'back'], [$p->refresh()->state, $this->balance(), $p->fee_state]);
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/cancel'))->assertSessionHasErrors('parcel');
        $this->assertSame(600, $this->balance(), 'it comes back once');
        $this->assertNull($this->in($this->site, fn () => Order::query()->find($first->id)->tracking_number));
        $this->send($first, $account)->assertSessionHasNoErrors();
        $this->assertSame($first->order_number.'-2', Parcel::query()->where(['order_id' => $first->id, 'live' => true])->sole()->reference);

        app(ShipFees::class)->saveFor($this->owner->id, ['prepaid_minor' => null, 'cod_minor' => null, 'credit_minor' => 0, 'blocked' => true, 'note' => null], $this->owner->id);
        $this->send($this->order(), $account)->assertSessionHasErrors('account');
    }

    public function test_a_refused_booking_gives_the_fee_back_and_hides_the_buyer(): void
    {
        app(ShipFees::class)->saveStandard(500, 500, $this->owner->id);
        $this->wallet(500);
        $account = $this->account();
        $this->courier(['*/api/cmu/create.json' => Http::response(['packages' => [['status' => 'Fail', 'waybill' => '', 'remarks' => ['Bad phone 9820144617 for Priya Nair, tok-very-secret']]]])]);
        $this->send($order = $this->order(), $account)->assertSessionHasErrors('parcel');
        $p = Parcel::query()->sole();
        $this->assertSame([S::FAILED, null, 500, 'confirmed'], [$p->state, $p->live, $this->balance(), $this->step($order)]);
        foreach ([$p->last_error, ...ParcelEvent::query()->pluck('detail')] as $text) {
            $this->assertDoesNotMatchRegularExpression('/9820144617|Priya|tok-very/', (string) $text);
        }
        // Wrong keys: the account says so, and nothing more is sent with it.
        $this->courier(['*/waybill/api/fetch/json/*' => Http::response([], 401)]);
        $this->send($order, $account)->assertSessionHasErrors('parcel');
        $this->assertSame([CourierAccount::PROBLEM, 500], [$account->refresh()->status, $this->balance()]);
        $this->send($order, $account)->assertSessionHasErrors('account');
    }

    public function test_an_unclear_booking_is_looked_up_and_never_made_twice(): void
    {
        app(ShipFees::class)->saveStandard(500, 500, $this->owner->id);
        $this->wallet(1000);
        $account = $this->account();
        $this->courier(['*/api/cmu/create.json' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
        $this->send($this->order(), $account)->assertSessionHasErrors('parcel');
        $p = Parcel::query()->sole();
        $this->assertSame([S::CHECKING, 500], [$p->state, $this->balance()], 'the fee waits with it');
        $this->get($this->tool($this->site, '/parcels/'.$p->uid))->assertOk()->assertSee('Is it booked?');

        // It was booked after all.
        $this->courier(['*/api/v1/packages/json/*' => Http::response(['ShipmentData' => [['Shipment' => ['AWB' => $p->ref('awb'), 'ReferenceNo' => $p->reference]]]])]);
        app(ParcelWork::class)->run($p->id);
        $this->assertSame([S::BOOKED, $p->ref('awb'), 500], [$p->refresh()->state, $p->awb, $this->balance()]);
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'create.json'));

        // Another one is not there, twice: then it is booked again with the same number.
        $this->courier(['*/api/cmu/create.json' => Http::sequence()->pushFailedConnection('cURL error 28')->push(['packages' => [['status' => 'Success', 'waybill' => '777777777777']]]), '*/api/v1/packages/json/*' => Http::response(['ShipmentData' => []])]);
        $this->send($this->order(), $account);
        $q = Parcel::query()->latest('id')->first();
        $this->assertSame(S::CHECKING, $q->state);
        app(ParcelWork::class)->run($q->id);
        $this->assertSame(S::CHECKING, $q->refresh()->state);
        app(ParcelWork::class)->run($q->id);
        $this->assertSame([S::BOOKED, 0], [$q->refresh()->state, $this->balance()]);

        // A worker that stopped in the middle leaves no parcel stuck, and the seller can settle it.
        $q->update(['state' => S::BOOKING, 'busy_until' => now()->subMinute(), 'booked_at' => null, 'awb' => null]);
        app(ParcelWork::class)->sweep();
        $this->assertSame(S::CHECKING, $q->refresh()->state);
        $this->post($this->tool($this->site, '/parcels/'.$q->uid.'/settle'), ['found' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame([S::FAILED, 500], [$q->refresh()->state, $this->balance()]);
    }

    public function test_many_orders_go_one_by_one_and_stop_when_the_wallet_is_empty(): void
    {
        $this->courier([]);
        app(ShipFees::class)->saveStandard(500, 500, $this->owner->id);
        $this->wallet(1000);
        $account = $this->account();
        $orders = [$this->order(), $this->order(), $this->order(['shipping_postal_code' => '12']), $this->order(), $this->order()];
        $this->get($this->tool($this->site, '/parcels/send'))->assertOk()->assertSee($orders[0]->order_number)->assertSee('no valid 6-digit pincode');
        $r = $this->post($this->tool($this->site, '/parcels/send'), ['account' => $account->id, 'orders' => array_map(fn (Order $o): int => $o->id, $orders)])->assertRedirect();
        $this->assertSame([2, 0], [Parcel::query()->where('state', S::BOOKED)->count(), $this->balance()]);
        $this->assertSame([$orders[2]->order_number, $orders[3]->order_number], array_keys($r->getSession()->get('not_sent')));
        $this->assertSame(1, $r->getSession()->get('not_tried'));
        $this->get($this->tool($this->site, '/parcels?show=pickup&courier=delhivery&pay=cod&q='.strtolower($orders[0]->order_number)))->assertOk()->assertSee($orders[0]->order_number)->assertDontSee($orders[1]->order_number);
        $this->get($this->tool($this->site, '/parcels?q=100%25&from=nonsense&show=zzz'))->assertOk();
    }

    public function test_logs_show_for_60_days_and_are_deleted_after_90(): void
    {
        $this->courier([]);
        $this->send($order = $this->order(), $this->account());
        $p = Parcel::query()->sole();
        $log = app(ParcelLog::class);
        $age = function (int $days) use ($p): void {
            $p->update(['order_placed_at' => now()->subDays($days)]);
            ParcelEvent::query()->update(['order_placed_at' => now()->subDays($days)]);
        };
        $lines = ParcelEvent::query()->count();
        $this->assertGreaterThan(1, $lines);
        $age(59);
        $this->assertCount($lines, $log->ofOrder($this->site->id, $order->id));
        $age(61);
        $this->assertCount(0, $log->ofOrder($this->site->id, $order->id));
        $this->assertCount($lines, $log->ofOrder($this->site->id, $order->id, true), 'the platform owner still sees it');
        $this->get($this->tool($this->site, '/parcels/'.$p->uid))->assertOk()->assertSee('This order is older.');
        $age(89);
        Artisan::call('parcels:prune-logs');
        $this->assertSame($lines, ParcelEvent::query()->count());
        $age(91);
        Artisan::call('parcels:prune-logs');
        $this->assertSame([0, 1], [ParcelEvent::query()->count(), Parcel::query()->count()]);
        $this->assertSame(0, Artisan::call('parcels:follow'));
    }

    public function test_other_people_see_nothing_and_the_owner_of_the_platform_runs_it(): void
    {
        $this->courier([]);
        $account = $this->account();
        $this->send($order = $this->order(), $account);
        $p = Parcel::query()->sole();
        $other = $this->site('other-store');
        $this->get($this->tool($other, '/parcels/'.$p->uid))->assertNotFound();
        $this->get($this->tool($other, '/couriers/'.$account->id))->assertNotFound();
        $this->send($order, $account);
        $this->actingAs($this->person());
        $this->get('http://127.0.0.1/sites/'.$this->site->id.'/parcels')->assertForbidden();
        $this->post('http://127.0.0.1/sites/'.$this->site->id.'/parcels/'.$p->uid.'/cancel')->assertForbidden();
        $this->get('http://127.0.0.1/platform/parcels')->assertForbidden();

        $boss = $this->person('super_admin');
        $at = 'http://127.0.0.1/platform/parcels';
        $this->actingAs($boss)->get($at)->assertOk()->assertSee('By courier');
        foreach (['/all', '/all?store=varnam&show=pickup', '/people', '/people?show=blocked&q=x', '/people/'.$this->owner->id, '/fees', '/couriers', '/'.$p->uid] as $path) {
            $this->actingAs($boss)->get($at.$path)->assertOk();
        }
        $this->put($at.'/fees', ['prepaid' => '₹5', 'cod' => '7.50'])->assertSessionHasNoErrors();
        $this->put($at.'/people/'.$this->owner->id, ['prepaid' => '', 'cod' => '3', 'credit' => '100', 'note' => 'Trusted'])->assertSessionHasNoErrors();
        $this->assertSame(['prepaid' => 500, 'cod' => 300, 'credit' => 10000, 'blocked' => false, 'own' => true], app(ShipFees::class)->of($this->owner->id));
        $this->put($at.'/couriers', ['shown' => ['parcels.delhivery', 'parcels.dtdc'], 'on' => ['parcels.dtdc']])->assertSessionHasNoErrors();
        $this->send($this->order(), $account)->assertSessionHasErrors('account');
        $this->get($this->tool($this->site, '/couriers'))->assertOk()->assertSee('DTDC');
    }
}
