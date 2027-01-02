<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BillingPlan;
use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Services\Billing\SuggestedPlans;
use App\Services\Billing\Trials;
use App\Services\Shipping\OwnCourier;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** The platform's own courier: every store sends with it, pays first, and the platform never books what is not paid. Answers are faked. */
final class BharatShipTest extends TestCase
{
    use MakesStores;

    private const AT = 'http://127.0.0.1/platform/parcels';

    private Tenant $site;

    private User $boss;

    private int $awb = 153854853300000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
        Cache::flush();
        $this->site = $this->site('varnam-bharat');
        $this->boss = $this->person('super_admin');
        $this->courier();
    }

    /** @param array<string, mixed> $answers */
    private function courier(array $answers = []): void
    {
        $rate = static fn (string $name, int $total, string $mode): array => ['courier_name' => $name, 'express_type' => $mode, 'edd' => '2027-01-08', 'charges_total' => $total, 'total_amount' => $total];
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($answers + [
            '*/api/authToken' => fn (Request $r) => $r['password'] === 'right-pass' ? Http::response(['token' => 'tok-of-ours']) : Http::response(['message' => 'Invalid credentials'], 401),
            '*/v1/create-warehouse' => Http::response(['status' => true, 'warehouse_id' => 256]),
            '*/v1/courier-list' => Http::response(['status' => true, 'data' => [['courier_name' => 'XpressBees', 'courier_code' => 'Xpress'], ['courier_name' => 'Delhivery', 'courier_code' => 'delhivery'], ['courier_name' => 'Delhivery B2B', 'courier_code' => 'delhiveryb2b']]]),
            '*/v1/rate-calculator' => fn (Request $r) => Http::response(['status' => true, 'data' => $r['express'] === 'air' ? [$rate('Delhivery', 90, 'air')] : [$rate('Delhivery', 60, 'surface'), $rate('XpressBees', 50, 'surface'), $rate('Delhivery B2B', 10, 'surface'), $rate('Unknown', 5, 'surface')]]),
            '*/v1/create-order' => fn () => Http::response(['status' => true, 'order_id' => 11557, 'waybill' => (string) ++$this->awb, 'message' => 'Order Placed successfully']),
            '*/v1/cancel-order' => Http::response(['status' => true, 'message' => 'Shipment cancelled successfully']),
            '*/shipment_lables/a1.pdf' => Http::response('%PDF-1.4 label', 200, ['Content-Type' => 'application/pdf']),
            '*/v1/order-label' => Http::response(['status' => true, 'label_url' => 'https://app.bharatship.com/shipment_lables/a1.pdf']),
        ]);
    }

    /** @param list<int> $codes oldest first */
    private function news(array $codes): void
    {
        $history = [];
        foreach ($codes as $i => $code) {
            $history[] = ['shipment_status' => $code, 'tracking_date' => '2027-01-02 0'.$i.':00:00', 'location' => 'Pune', 'log_desc' => null, 'status_title' => 'x'];
        }
        $this->courier(['*/v1/tracking-order' => Http::response(['status' => true, 'data' => ['summary' => ['shipment_status' => end($codes)], 'history' => array_reverse($history)]])]);
        Parcel::query()->update(['asked_at' => null]);
    }

    /** Connects the platform's account, sets 10% + ₹5, and switches it on. */
    private function open(bool $cod = true): void
    {
        $this->actingAs($this->boss)->put(self::AT.'/bharatship', ['email' => 'owner@example.com', 'password' => 'right-pass'])->assertSessionHasNoErrors();
        $this->put(self::AT.'/bharatship/prices', ['percent' => '10', 'fixed' => '5', 'back' => '100'])->assertSessionHasNoErrors();
        app(ToolSwitches::class)->save(['parcels.studio', OwnCourier::COD], $cod ? ['parcels.studio', OwnCourier::COD] : ['parcels.studio'], $this->boss->id);
    }

    private function use(): CourierAccount
    {
        $this->post($this->tool($this->site, '/couriers/connect/studio'), ['box' => ['length' => 20, 'width' => 15, 'height' => 10],
            'pickup' => ['name' => 'Asha', 'phone' => '9876543210', 'address' => '12 MG Road, Camp', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001', 'email' => '']])->assertSessionHasNoErrors()->assertRedirect();

        return CourierAccount::query()->where('courier', 'studio')->sole();
    }

    private function wallet(int $minor): void
    {
        app(WalletService::class)->account($this->owner);
        DB::table('wallet_accounts')->where('user_id', $this->owner->id)->update(['balance_minor' => $minor]);
    }

    private function balance(): int
    {
        return (int) DB::table('wallet_accounts')->where('user_id', $this->owner->id)->value('balance_minor');
    }

    /** A shopper buys one saree at the store, cash on delivery. */
    private function bought(): Order
    {
        $product = $this->in($this->site, fn () => \App\Models\SiteProduct::query()->where('slug', 'chanderi-saree')->first()) ?? $this->product($this->site, 'Chanderi saree', 185000, 50);
        $this->shopper($this->site);
        $this->post($this->host($this->site).'/cart/add', ['product_id' => $product->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post($this->host($this->site).'/checkout', $this->address())->assertSessionHasNoErrors();

        return $this->in($this->site, fn (): Order => Order::query()->latest('id')->firstOrFail());
    }

    private function send(Order $order, CourierAccount $a, ?string $option): \Illuminate\Testing\TestResponse
    {
        return $this->post($this->tool($this->site, '/orders/'.$order->id.'/send'), ['account' => $a->id, 'grams' => 750, 'length' => 30, 'width' => 20, 'height' => 5] + ($option === null ? [] : ['option' => $option, 'quoted' => $a->id]));
    }

    private function refresh(Parcel $p): Parcel
    {
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/refresh'))->assertSessionHasNoErrors();

        return $p->refresh();
    }

    /** Stores and shoppers know it as Studio Courier. Who is behind it is for the platform owner only. */
    public function test_stores_and_shoppers_never_see_who_is_behind_it(): void
    {
        $name = '/bharat.{0,2}ship/i';
        $this->open();
        $see = function (string $url) use ($name): string {
            $html = (string) $this->followingRedirects()->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression($name, $html, $url);

            return $html;
        };
        $this->actingAs($this->owner);
        foreach (['/couriers', '/couriers/connect/studio', '/parcels'] as $path) {
            $see($this->tool($this->site, $path));
        }
        $this->wallet(100000);
        $this->courier(['*/v1/create-warehouse' => Http::response(['status' => false, 'message' => 'Bharat Ship: see https://app.bharatship.com/help?x=1 or mail help@bharatship.com'])]);
        $this->post($this->tool($this->site, '/couriers/connect/studio'), ['box' => ['length' => 20, 'width' => 15, 'height' => 10],
            'pickup' => ['name' => 'Asha', 'phone' => '9876543210', 'address' => '12 MG Road, Camp', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001', 'email' => '']])->assertSessionHasErrors('name');
        $this->assertDoesNotMatchRegularExpression($name, session('errors')->first());
        $this->courier();
        $a = $this->use();
        $this->assertSame('Studio Courier', $a->name);

        // Refused, unclear, and one that goes through, with its name in every text it sends.
        $this->courier(['*/v1/create-order' => Http::response(['status' => false, 'message' => 'BharatShip wallet is low, open app.bharatship.com/wallet'])]);
        $first = $this->bought();
        $this->send($first, $a, 'Xpress.surface.6000')->assertSessionHasErrors('parcel');
        $this->assertDoesNotMatchRegularExpression($name, session('errors')->first());
        $this->courier(['*/v1/create-order' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
        $second = $this->bought();
        $this->send($second, $a, 'Xpress.surface.6000');
        $this->courier();
        $third = $this->bought();
        $this->send($third, $a, null);
        $see($this->tool($this->site, '/orders/'.$third->id.'/send'));
        $this->send($third, $a, 'delhivery.surface.7100')->assertSessionHasNoErrors();
        $p = Parcel::query()->where('order_id', $third->id)->sole();
        $this->courier(['*/v1/tracking-order' => Http::response(['status' => true, 'data' => ['summary' => ['shipment_status' => 4], 'history' => [['shipment_status' => 4, 'tracking_date' => '2027-01-02 01:00:00', 'location' => 'BharatShip Hub Pune', 'log_desc' => 'Scanned by Bharatship', 'status_title' => 'x']]]])]);
        $this->assertSame(S::IN_TRANSIT, $this->refresh($p)->state);
        foreach ([$first, $second, $third] as $order) {
            $see($this->tool($this->site, '/orders/'.$order->id));
            $see($this->tool($this->site, '/parcels/'.Parcel::query()->where('order_id', $order->id)->sole()->uid));
        }
        foreach (['/couriers', '/couriers/'.$a->id, '/parcels', '/orders'] as $path) {
            $see($this->tool($this->site, $path));
        }
        $see(route('billing.index'));
        $this->assertSame('Delhivery', $this->in($this->site, fn () => Order::query()->find($third->id)->courier), 'the shopper sees who carries it');
        $this->assertDoesNotMatchRegularExpression($name, $this->in($this->site, fn () => Order::query()->find($third->id)->toJson()));
        foreach (['ship_parcels', 'ship_events', 'ship_accounts'] as $table) {
            $rows = DB::table($table)->get();
            $this->assertNotEmpty($rows, $table);
            $this->assertDoesNotMatchRegularExpression($name, $rows->toJson(), $table);
        }
        // A file that is no label is not handed on, and the seller is not sent there.
        $this->courier(['*/shipment_lables/a1.pdf' => Http::response('<html>Bharatship</html>')]);
        $this->get($this->tool($this->site, '/parcels/'.$p->uid.'/label'))->assertRedirect($this->tool($this->site, '/parcels/'.$p->uid))->assertSessionHasErrors('parcel');
        $this->assertDoesNotMatchRegularExpression($name, session('errors')->first());
    }

    public function test_from_a_free_trial_to_a_delivered_parcel(): void
    {
        $this->open();
        app(SuggestedPlans::class)->add();
        BillingPlan::query()->update(['active' => true]);
        $workspace = DB::table('workspaces')->where('owner_id', $this->owner->id)->value('id');
        app(Trials::class)->start($this->owner, $workspace, DB::table('billing_plan_prices')->where('amount_minor', '>', 0)->value('plan_id'));
        $order = $this->bought();
        $this->get($this->tool($this->site, '/couriers'))->assertOk()->assertSee('Studio Courier')->assertSee('Use it');
        $this->get($this->tool($this->site, '/couriers/connect/studio'))->assertOk()->assertDontSee('Get the keys');
        $a = $this->use();
        $this->assertSame(['256', 'active', []], [$a->setting('place'), $a->status, $a->credentials]);
        $this->wallet(20000);

        // Without a choice the prices are shown first: our part is on top, and the store never sees our cost.
        $this->send($order, $a, null)->assertRedirect($this->tool($this->site, '/orders/'.$order->id.'/send'));
        $this->assertSame(0, Parcel::query()->count());
        $page = $this->get($this->tool($this->site, '/orders/'.$order->id.'/send'))->assertOk()->assertSee('XpressBees by road, ₹60')->assertSee('Delhivery by road, ₹71')->assertSee('Delhivery by air, ₹104')->assertDontSee('B2B')->assertDontSee('Unknown');
        $page->assertSee('value="Xpress.surface.6000"', false);

        $this->send($order, $a, 'delhivery.surface.7100')->assertSessionHasNoErrors();
        $p = Parcel::query()->sole();
        $this->assertSame([S::BOOKED, 7100, 6000, 6000, 'held', 'Delhivery'], [$p->state, $p->fee_minor, $p->cost_minor, $p->hold_minor, $p->hold_state, $p->carrier]);
        $this->assertSame(20000 - 7100 - 6000, $this->balance());
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/create-order') && $r->hasHeader('Authorization', 'Bearer tok-of-ours') && $r['courier_code'] === 'delhivery' && $r['express'] === 'surface' && $r['pickup_address_id'] === '256'
            && $r['payment_mode'] === 'COD' && $r['cod_amount'] == $p->cod_minor / 100 && $r['weight'] === [0.75] && $r['phone_number'] === '9820144617' && $r['client_order_id'] === $p->reference);
        $this->get($this->tool($this->site, '/parcels/'.$p->uid))->assertOk()->assertSee('₹71')->assertSee('Held for a return')->assertDontSee('charges you');
        $this->get($this->tool($this->site, '/parcels/'.$p->uid.'/label'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4 label', false);
        $this->actingAs($this->boss)->get(self::AT.'/'.$p->uid)->assertOk()->assertSee('BharatShip charges you')->assertSee('₹11');

        $this->news([1, 3, 4]);
        $this->assertSame(S::IN_TRANSIT, $this->refresh($p)->state);
        $this->news([1, 3, 4, 22, 5]);
        $this->assertSame([S::DELIVERED, 'back', 'due', 20000 - 7100], [$this->refresh($p)->state, $p->hold_state, $p->cash_state, $this->balance()]);
        $this->assertSame('delivered', $this->in($this->site, fn () => Order::query()->find($order->id)->status));

        // Cash that was missed at that moment is found by the next run, also when nothing was held.
        $p->update(['cash_state' => 'none', 'hold_state' => 'none']);
        Artisan::call('parcels:follow');
        $this->assertSame(['due', 20000 - 7100], [$p->refresh()->cash_state, $this->balance()]);

        // The cash reaches the wallet when the owner says it arrived, and only once.
        $this->actingAs($this->boss)->get(self::AT.'/cash')->assertOk()->assertSee($p->order_number);
        $this->post(self::AT.'/cash', ['parcels' => [$p->id]])->assertSessionHasNoErrors();
        $this->post(self::AT.'/cash', ['parcels' => [$p->id]]);
        $this->assertSame(20000 - 7100 + $p->cod_minor, $this->balance());
        $this->actingAs($this->owner)->get(route('billing.index'))->assertOk();
    }

    public function test_nothing_is_booked_that_is_not_paid_or_costs_more_than_shown(): void
    {
        $this->open();
        $a = $this->use();
        $order = $this->bought();
        $booked = fn (): int => Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/create-order'))->count();
        $this->wallet(11999);
        $this->send($order, $a, 'Xpress.surface.6000')->assertSessionHasNoErrors();
        $this->wallet(10999);
        $this->send($second = $this->bought(), $a, 'Xpress.surface.6000')->assertSessionHasErrors('parcel');
        $this->assertSame([10999, 1], [$this->balance(), $booked()], 'one paisa short: the courier is not asked');
        $this->wallet(50000);
        $this->send($second, $a, 'Xpress.surface.5900')->assertSessionHasErrors('parcel');
        $this->send($second, $a, 'delhiveryb2b.surface.9900')->assertSessionHasErrors('parcel');
        $this->assertSame([50000, 1], [$this->balance(), $booked()]);

        // Cancelled before pickup, or refused: price and return money come back.
        $p = Parcel::query()->where('order_id', $order->id)->sole();
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/cancel'))->assertSessionHasNoErrors();
        $this->assertSame([61000, 'back', 'back'], [$this->balance(), $p->refresh()->fee_state, $p->hold_state]);
        $this->courier(['*/v1/create-order' => Http::response(['status' => false, 'message' => 'Pincode is not serviceable'])]);
        $this->send($second, $a, 'Xpress.surface.6000')->assertSessionHasErrors('parcel');
        $this->assertSame(61000, $this->balance());
        Artisan::call('parcels:follow');
        $this->assertSame(61000, $this->balance());
    }

    public function test_only_the_platform_owner_settles_an_unclear_booking(): void
    {
        $this->open();
        $a = $this->use();
        $this->wallet(50000);
        $this->courier(['*/v1/create-order' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
        $this->send($this->bought(), $a, 'Xpress.surface.6000');
        $p = Parcel::query()->sole();
        $this->assertSame([S::CHECKING, 39000], [$p->state, $this->balance()]);
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/settle'), ['found' => 'no'])->assertSessionHasErrors('parcel');
        $this->post(self::AT.'/'.$p->uid.'/settle', ['found' => 'no'])->assertForbidden();
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/refresh'));
        $this->assertSame([S::CHECKING, 1, 39000], [$p->refresh()->state, Parcel::query()->count(), $this->balance()], 'never booked again by itself');
        $this->get($this->tool($this->site, '/parcels/'.$p->uid))->assertOk()->assertSee('We are checking this one')->assertDontSee('It is not there');
        $this->actingAs($this->boss)->get(self::AT.'/'.$p->uid)->assertOk()->assertSee('It is not there')->assertSee($p->reference);
        $this->post(self::AT.'/'.$p->uid.'/settle', ['found' => 'yes', 'awb' => 'XB123'])->assertSessionHasNoErrors();
        $this->assertSame([S::BOOKED, 'XB123', 'XpressBees'], [$p->refresh()->state, $p->awb, $p->carrier]);

        // It came back: the money held for that is used, and there is no cash to pass on.
        $this->news([1, 4, 12, 7]);
        $this->assertSame([S::RETURNED, 'kept', 'none', 39000], [$this->refresh($p)->state, $p->hold_state, $p->cash_state, $this->balance()]);
        // More weight than was said, once however often the button is pressed.
        $more = ['way' => 'take', 'amount' => '25', 'why' => 'Measured 1.5 kg', 'once' => (string) Str::uuid()];
        $this->actingAs($this->boss)->post(self::AT.'/'.$p->uid.'/correct', $more)->assertSessionHasNoErrors();
        $this->post(self::AT.'/'.$p->uid.'/correct', $more);
        $this->assertSame([36500, 2500], [$this->balance(), $p->refresh()->fixed_minor]);
        $this->post(self::AT.'/'.$p->uid.'/correct', ['amount' => '9999', 'once' => (string) Str::uuid()] + $more)->assertSessionHasErrors('amount');
    }

    public function test_the_account_is_tried_kept_secret_and_can_be_switched_off(): void
    {
        $this->get($this->tool($this->site, '/couriers'))->assertOk()->assertSee('Your own Delhivery One account')->assertDontSee('No courier account needed');
        $this->actingAs($this->boss)->get(self::AT.'/bharatship')->assertOk();
        $this->put(self::AT.'/bharatship', ['email' => 'owner@example.com', 'password' => 'wrong-pass'])->assertSessionHasErrors('password');
        $this->assertFalse(app(OwnCourier::class)->ready());
        $this->open(cod: false);
        $this->assertStringNotContainsString('right-pass', (string) DB::table('platform_settings')->pluck('value')->implode(' '));
        $this->get(self::AT.'/bharatship')->assertOk()->assertDontSee('right-pass')->assertSee('owner@example.com');
        $this->actingAs($this->owner)->get(self::AT.'/bharatship')->assertForbidden();
        $this->put(self::AT.'/bharatship/prices', ['percent' => '0', 'fixed' => '0', 'back' => '0'])->assertForbidden();

        $a = $this->use();
        $this->wallet(50000);
        $order = $this->bought();
        $this->send($order, $a, 'Xpress.surface.6000')->assertSessionHasErrors('order');
        $this->assertSame([0, 50000], [Parcel::query()->count(), $this->balance()], 'cash on delivery has its own switch');
        $this->in($this->site, fn () => Order::query()->whereKey($order->id)->update(['payment_status' => 'paid']));
        // Another price for this person.
        $this->actingAs($this->boss)->put(self::AT.'/people/'.$this->owner->id, ['ours_percent' => '0', 'ours_fixed' => '2'])->assertSessionHasNoErrors();
        $this->get(self::AT.'/people/'.$this->owner->id)->assertOk()->assertSee('Your part with BharatShip');
        // Sent together with others: the cheapest courier, booked by the queue.
        $this->post($this->tool($this->site, '/parcels/send'), ['account' => $a->id, 'orders' => [$order->id]])->assertSessionHasNoErrors();
        $p = Parcel::query()->sole();
        $this->assertSame([S::BOOKED, 5200, 'Xpress.surface', 50000 - 5200 - 5000], [$p->state, $p->fee_minor, $p->option, $this->balance()]);

        // The password was changed there: nothing new, and the store is not blamed.
        DB::table('platform_settings')->where('key', OwnCourier::TOKEN)->delete();
        $this->courier(['*/api/authToken' => Http::response(['message' => 'Invalid credentials'], 401)]);
        Parcel::query()->update(['asked_at' => null]);
        $this->post($this->tool($this->site, '/parcels/'.$p->uid.'/refresh'));
        $this->assertSame('active', $a->refresh()->status);
        $this->assertNotNull(app(OwnCourier::class)->trouble());
        $this->actingAs($this->boss)->get(self::AT)->assertOk()->assertSee('Enter them again');
        $this->get(self::AT.'/couriers')->assertOk()->assertSee('Your own account');
    }
}
