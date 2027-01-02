<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Platform\CourierCatalog;
use App\Platform\ToolCatalog;
use App\Services\Shipping\Carriers\Consignment;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Shipping\ParcelStates as S;
use App\Support\Barcode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** What each courier is sent and how its answers are read. Nothing leaves this computer. */
final class CouriersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function account(string $courier, array $keys, array $settings = []): CourierAccount
    {
        return new CourierAccount(['courier' => $courier, 'name' => 'Mine', 'credentials' => $keys, 'settings' => $settings + ['mode' => 'live', 'place' => 'Main', 'pickup' => ['name' => 'Asha', 'phone' => '9876543210', 'address' => '12 MG Road, Camp', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001', 'email' => 'a@b.test']]]);
    }

    private function parcel(array $more = []): Parcel
    {
        return new Parcel($more + ['uid' => 'u-1', 'reference' => 'ORD-7']);
    }

    private function goods(int $cod = 0, ?string $option = null): Consignment
    {
        return new Consignment('ORD-7', CarbonImmutable::parse('2026-12-30 10:00', 'UTC'), 'Priya Nair', '9820144617', 'priya@example.com', 'Flat 3B, 14 Lane 6', 'Jaipur', 'Rajasthan', '302001',
            [['name' => 'Saree & blouse', 'sku' => 'SR-1', 'quantity' => 2, 'minor' => 50000, 'hsn' => '5007']], 100000, $cod, 750, 30, 20, 5, $option);
    }

    public function test_every_courier_has_a_switch_and_a_complete_entry(): void
    {
        foreach (CourierCatalog::all() as $key => $c) {
            $tool = ToolCatalog::find('parcels.'.$key);
            $this->assertNotNull($tool, $key);
            $this->assertSame(! $c['tried'], $tool['starts_off'] ?? false, $key);
            $this->assertContains($c['place'], $key === CourierCatalog::OURS ? ['ours'] : ['typed', 'list', 'address'], $key);
            foreach ($c['fields'] as $field) {
                $this->assertNotEmpty($field['label'].$field['type'], $key);
            }
            $this->assertInstanceOf($c['class'], CourierCatalog::carrier($key));
        }
    }

    public function test_delhivery(): void
    {
        Http::fake([
            '*/waybill/api/fetch/json/*' => Http::response('"5901234567890"'),
            '*/api/cmu/create.json' => Http::response(['success' => true, 'packages' => [['status' => 'Success', 'waybill' => '5901234567890', 'sort_code' => 'JAI/X']]]),
            '*/api/v1/packages/json/*' => Http::response(['ShipmentData' => [['Shipment' => ['AWB' => '5901234567890', 'ReferenceNo' => 'ORD-7', 'Status' => ['Status' => 'In Transit', 'StatusType' => 'UD', 'Instructions' => 'Bag received'],
                'Scans' => [['ScanDetail' => ['ScanDateTime' => '2026-12-31T10:15:00', 'Scan' => 'In Transit', 'ScannedLocation' => 'Pune_Hub', 'Instructions' => 'Bag received']]]]]]]),
            '*/api/p/edit' => Http::response(['status' => true]),
        ]);
        $a = $this->account('delhivery', ['token' => 'tok-1', 'client' => 'VARNAM']);
        $c = CourierCatalog::carrier('delhivery');
        $b = $c->book($a, $p = $this->parcel(), $this->goods(100000));
        $this->assertSame('5901234567890', $b->awb);
        $this->assertSame('5901234567890', $p->ref('awb'), 'the number is known before the booking is sent');
        Http::assertSent(function (Request $r): bool {
            if (! str_contains($r->url(), 'create.json')) {
                return false;
            }
            $json = json_decode(rawurldecode(substr($r->body(), strlen('format=json&data='))), true);

            return $r->hasHeader('Authorization', 'Token tok-1') && $json['pickup_location']['name'] === 'Main' && $json['shipments'][0]['payment_mode'] === 'COD' && $json['shipments'][0]['cod_amount'] === '1000'
                && $json['shipments'][0]['weight'] === '750' && ! str_contains($json['shipments'][0]['products_desc'], '&');
        });
        $news = $c->track($a, [$this->parcel(['awb' => $b->awb])])[$b->awb];
        $this->assertSame(S::IN_TRANSIT, $news->state);
        $this->assertSame('2026-12-31 04:45', $news->scans[0]->at->format('Y-m-d H:i'), 'Indian time');
        $this->assertSame($b->awb, $c->find($a, $p)->awb);
        $c->cancel($a, $this->parcel(['awb' => $b->awb]));
    }

    public function test_shiprocket_goes_on_where_it_stopped(): void
    {
        Http::fake([
            '*/auth/login' => Http::response(['token' => 'jwt-1']),
            '*/orders/create/adhoc' => Http::response(['order_id' => 11, 'shipment_id' => 22]),
            '*/courier/assign/awb' => Http::sequence()->push('', 502)->push(['awb_assign_status' => 1, 'response' => ['data' => ['awb_code' => 'SR123', 'courier_name' => 'Delhivery Surface']]]),
            '*/courier/generate/pickup' => Http::response(['pickup_status' => 1]),
            '*/courier/track/awbs' => Http::response(['SR123' => ['tracking_data' => ['shipment_status' => 17, 'shipment_track' => [['current_status' => 'Out For Delivery']], 'shipment_track_activities' => [['date' => '2026-12-31 09:00:00', 'activity' => 'Out', 'location' => 'Jaipur', 'sr-status-label' => 'OUT FOR DELIVERY']]]]]),
            '*/courier/serviceability/*' => Http::response(['data' => ['available_courier_companies' => [['courier_company_id' => 5, 'courier_name' => 'B', 'rate' => 90], ['courier_company_id' => 6, 'courier_name' => 'A', 'rate' => 61.5, 'estimated_delivery_days' => '3']]]]),
        ]);
        $a = $this->account('shiprocket', ['email' => 'api@b.test', 'password' => 'pw-secret']);
        $c = CourierCatalog::carrier('shiprocket');
        $this->assertSame(['6', 6150, '3 days'], [($o = $c->options($a, $this->goods())[0])->id, $o->minor, $o->days], 'cheapest first');
        $p = $this->parcel();
        try {
            $c->book($a, $p, $this->goods());
            $this->fail('a broken answer is no booking');
        } catch (CourierFailed $e) {
            $this->assertSame(CourierFailed::UNSURE, $e->why);
        }
        $this->assertSame('SR123', $c->book($a, $p, $this->goods())->awb);
        $this->assertCount(1, Http::recorded(fn (Request $r): bool => str_contains($r->url(), 'adhoc')), 'the order is made once');
        $this->assertSame(S::OUT, $c->track($a, [$this->parcel(['awb' => 'SR123'])])['SR123']->state);
    }

    public function test_nimbuspost_says_no_with_a_good_status(): void
    {
        Http::fake(['*/users/login' => Http::response(['status' => true, 'data' => 'jwt']),
            '*/shipments' => Http::sequence()->push(['status' => false, 'message' => 'Low wallet balance'])->push(['status' => true, 'data' => ['awb_number' => 'NB1', 'courier_name' => 'Xpressbees', 'label' => 'https://x.test/l.pdf']]),
            '*/shipments/track/bulk' => Http::response(['status' => true, 'data' => [['awb_number' => 'NB1', 'status' => 'rto', 'history' => [['status_code' => 'RT-DL', 'event_time' => '2026-12-31 12:00', 'message' => 'Back at seller', 'location' => 'Pune']]]]])]);
        $a = $this->account('nimbuspost', ['email' => 'a@b.test', 'password' => 'pw-secret']);
        $c = CourierCatalog::carrier('nimbuspost');
        try {
            $c->book($a, $this->parcel(), $this->goods());
            $this->fail('refused');
        } catch (CourierFailed $e) {
            $this->assertSame(CourierFailed::REFUSED, $e->why);
            $this->assertStringContainsString('Low wallet balance', $e->getMessage());
        }
        $this->assertSame('NB1', $c->book($a, $this->parcel(), $this->goods(0, '4'))->awb);
        $this->assertSame(S::RETURNED, $c->track($a, [$this->parcel(['awb' => 'NB1'])])['NB1']->state);
    }

    public function test_ithink_takes_the_cheapest_courier_by_itself(): void
    {
        Http::fake(['*/rate/check.json' => Http::response(['status' => 'success', 'data' => [['logistic_name' => 'Xpressbees', 'rate' => 80, 'prepaid' => 'Y', 'cod' => 'Y'], ['logistic_name' => 'Delhivery', 'rate' => 60, 'prepaid' => 'Y', 'cod' => 'N']]]),
            '*/order/add.json' => Http::response(['status' => 'success', 'data' => ['1' => ['status' => 'Success', 'waybill' => 'IT9', 'logistic_name' => 'Delhivery']]]),
            '*/order/track.json' => Http::response(['status' => 'success', 'data' => ['IT9' => ['current_status' => 'Delivered', 'current_status_code' => 'DL', 'scan_details' => [['scan_date_time' => '2026-12-31 15:00:00', 'status' => 'Delivered', 'scan_location' => 'Jaipur']]]]]),
            '*/warehouse/get.json' => Http::response(['status' => 'error', 'html_message' => 'Invalid access token'])]);
        $a = $this->account('ithink', ['access_token' => 'at', 'secret_key' => 'sk']);
        $c = CourierCatalog::carrier('ithink');
        $this->assertSame('IT9', $c->book($a, $this->parcel(), $this->goods())->awb);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'add.json') && $r['data']['logistics'] === 'delhivery');
        $this->assertSame(S::DELIVERED, $c->track($a, [$this->parcel(['awb' => 'IT9'])])['IT9']->state);
        $this->expectExceptionObject(CourierFailed::keys('iThink Logistics did not accept the keys: Invalid access token.'));
        $c->check($a);
    }

    public function test_the_three_contract_couriers(): void
    {
        Http::fake([
            '*elite.ekartlogistics.in/integrations/v2/auth/token/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/api/v1/package/create' => Http::response(['status' => true, 'tracking_id' => 'EK1', 'vendor' => 'EKART']),
            '*/api/v1/track/EK1' => Http::response(['track' => ['status' => 'Picked Up', 'ctime' => 1767160800000]]),
            '*/token/v1/login' => Http::response(['JWTToken' => 'bd']),
            '*/GenerateWayBill' => Http::response(['GenerateWayBillResult' => ['AWBNo' => 'BD1', 'IsError' => false]]),
            '*/tracking/v1/shipment*' => Http::response(['ShipmentData' => ['Shipment' => [['Status' => 'Shipment Delivered', 'StatusType' => 'DL', 'Scans' => [['ScanDetail' => ['Scan' => 'Shipment Delivered', 'ScanDate' => '31-Dec-2026', 'ScanTime' => '14:10', 'ScannedLocation' => 'JAIPUR']]]]]]]),
            '*/consignment/softdata' => Http::response(['data' => [['success' => true, 'reference_number' => 'DT1']]]),
            '*/api/dtdc/authenticate*' => Http::response('abcdefgh:12345'),
            '*/getTrackDetails' => Http::response(['trackHeader' => ['strStatus' => 'In Transit'], 'trackDetails' => [['strAction' => 'Dispatched', 'strActionDate' => '31122026', 'strActionTime' => '0930', 'strOrigin' => 'PUNE']]]),
        ]);
        foreach (['ekart' => ['EK1', S::PICKED_UP, ['client_id' => 'c', 'username' => 'u', 'password' => 'pw-secret', 'gstin' => '27ABCDE1234F1Z5']], 'bluedart' => ['BD1', S::DELIVERED, ['client_id' => 'c', 'client_secret' => 's', 'login_id' => 'l', 'licence_key' => 'k', 'area' => 'PNQ', 'customer_code' => '1']],
            'dtdc' => ['DT1', S::IN_TRANSIT, ['api_key' => 'k', 'customer_code' => '1', 'tracking_user' => 'u', 'tracking_password' => 'p']]] as $key => [$awb, $state, $keys]) {
            $a = $this->account($key, $keys);
            $c = CourierCatalog::carrier($key);
            $this->assertSame($awb, $c->book($a, $this->parcel(), $this->goods(100000))->awb, $key);
            $this->assertSame($state, $c->track($a, [$this->parcel(['awb' => $awb])])[$awb]->state, $key);
            $this->assertFalse($c->repeats(), $key);
        }
    }

    public function test_failures_are_told_apart(): void
    {
        $a = $this->account('ekart', ['client_id' => 'c', 'username' => 'u', 'password' => 'pw-secret']);
        $a->fill(['access_token' => 'tok', 'token_expires_at' => now()->addHour()]);
        $why = function (callable $answer) use ($a): string {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*/package/create' => $answer, '*' => Http::response([], 500)]);
            try {
                CourierCatalog::carrier('ekart')->book($a, $this->parcel(), $this->goods());
            } catch (CourierFailed $e) {
                return $e->why;
            }

            return 'booked';
        };
        $this->assertSame(CourierFailed::LATER, $why(fn () => throw new ConnectionException('cURL error 7: refused')), 'never reached it');
        $this->assertSame(CourierFailed::UNSURE, $why(fn () => throw new ConnectionException('cURL error 28: timed out')));
        $this->assertSame(CourierFailed::UNSURE, $why(fn () => Http::response('', 503)));
        $this->assertSame(CourierFailed::UNSURE, $why(fn () => Http::response('<html>')));
        $this->assertSame(CourierFailed::LATER, $why(fn () => Http::response([], 429)));
        $this->assertSame(CourierFailed::REFUSED, $why(fn () => Http::response(['message' => 'No'], 400)));
    }

    public function test_a_barcode_has_the_right_check_sign(): void
    {
        // The textbook example: PJJ123C has check sign 54 in code set A (start 103); set B starts with 104, so one more.
        $this->assertSame([104, 48, 42, 42, 17, 18, 19, 35, 55, 106], Barcode::signs('PJJ123C'));
        $this->assertStringContainsString('<svg', Barcode::svg('SR123'));
    }
}
