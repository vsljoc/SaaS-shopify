<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\Couriers;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;

/** Blue Dart's API gateway. Written from a public client of it: try it with a real account before customers use it. */
final class BlueDart extends HttpCarrier
{
    protected function name(): string
    {
        return 'Blue Dart';
    }

    private function api(CourierAccount $a, string $token = ''): PendingRequest
    {
        $http = $this->http()->baseUrl($a->isTest() ? 'https://apigateway-sandbox.bluedart.com' : 'https://apigateway.bluedart.com');

        return $token === '' ? $http : $http->withHeaders(['JWTToken' => $token]);
    }

    protected function newToken(CourierAccount $account): array
    {
        $r = $this->ask(fn (): Response => $this->api($account)->withHeaders(['ClientID' => $account->key('client_id'), 'clientSecret' => $account->key('client_secret')])->get('/in/transportation/token/v1/login'));

        return [(string) $r->json('JWTToken'), 22 * 3600];
    }

    private function profile(CourierAccount $a): array
    {
        return ['LoginID' => $a->key('login_id'), 'LicenceKey' => $a->key('licence_key'), 'Api_type' => 'S', 'Area' => $a->key('area'), 'Customercode' => $a->key('customer_code'), 'IsAdmin' => 'false', 'Version' => '1.10'];
    }

    public function check(CourierAccount $account): void
    {
        $this->token($account, true);
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        [$t1, $t2, $t3] = Consignment::lines($c->address.', '.$c->city, 30, 3);
        [$f1, $f2, $f3] = Consignment::lines($account->pickup('address').', '.$account->pickup('city'), 30, 3);
        $now = now(self::ZONE);
        $pickup = $now->hour < 14 ? $now : $now->addDay();
        $r = $this->withToken($account, fn (string $t): Response => $this->api($account, $t)->post('/in/transportation/waybill/v1/GenerateWayBill', ['Request' => [
            'Consignee' => ['ConsigneeName' => mb_substr($c->name, 0, 30), 'ConsigneeAttention' => mb_substr($c->name, 0, 30), 'ConsigneeAddress1' => $t1, 'ConsigneeAddress2' => $t2, 'ConsigneeAddress3' => $t3, 'ConsigneePincode' => $c->pincode,
                'ConsigneeMobile' => $c->phone, 'ConsigneeTelephone' => '', 'ConsigneeEmailID' => $c->email],
            'Shipper' => ['CustomerName' => mb_substr($account->pickup('name'), 0, 30), 'Sender' => mb_substr($account->pickup('name'), 0, 20), 'CustomerAddress1' => $f1, 'CustomerAddress2' => $f2, 'CustomerAddress3' => $f3, 'CustomerPincode' => $account->pickup('pincode'),
                'CustomerMobile' => $account->pickup('phone'), 'CustomerTelephone' => '', 'CustomerEmailID' => $account->pickup('email'), 'CustomerCode' => $account->key('customer_code'), 'OriginArea' => $account->key('area'), 'IsToPayCustomer' => false],
            'Services' => ['ActualWeight' => (string) $c->kilos(), 'CollectableAmount' => $c->rupees($c->codMinor), 'DeclaredValue' => $c->rupees($c->valueMinor), 'Commodity' => ['CommodityDetail1' => mb_substr($c->contents(30), 0, 30)], 'CreditReferenceNo' => $c->reference,
                'Dimensions' => [['Breadth' => $c->width, 'Count' => 1, 'Height' => $c->height, 'Length' => $c->length]], 'PickupDate' => '/Date('.$pickup->startOfDay()->getTimestampMs().')/', 'PickupTime' => '1600', 'PieceCount' => '1',
                'ProductCode' => in_array($account->setting('service'), ['A', 'D', 'E'], true) ? $account->setting('service') : 'A', 'ProductType' => 'Dutables', 'SubProductCode' => $c->isCod() ? 'C' : 'P', 'RegisterPickup' => true, 'SpecialInstruction' => ''],
            'Returnadds' => ['ReturnAddress1' => $f1, 'ReturnAddress2' => $f2, 'ReturnAddress3' => $f3, 'ReturnPincode' => $account->pickup('pincode'), 'ReturnMobile' => $account->pickup('phone'), 'ReturnContact' => mb_substr($account->pickup('name'), 0, 20)],
        ], 'Profile' => $this->profile($account)]), true);
        $d = (array) $r->json('GenerateWayBillResult', []);
        $awb = trim((string) ($d['AWBNo'] ?? ''));
        if ($awb === '' || ($d['IsError'] ?? false) === true) {
            throw $d === [] && $this->reason($r) === '' ? CourierFailed::unsure('Blue Dart gave an answer we could not read.')
                : CourierFailed::refused('Blue Dart refused it'.$this->because(self::words(array_column(self::many($d['Status'] ?? []), 'StatusInformation')) ?: $this->reason($r)));
        }

        return new Booking($awb, 'Blue Dart', Couriers::trackingUrl('bluedart', $awb), refs: $this->keepLabel($parcel, $d['AWBPrintContent'] ?? null));
    }

    /** The label comes only once, with the booking. @return array<string, string> */
    private function keepLabel(Parcel $parcel, mixed $print): array
    {
        $pdf = is_array($print) ? implode('', array_map(static fn ($b): string => chr((int) $b & 255), $print)) : (string) base64_decode((string) $print, true);
        if (! str_starts_with($pdf, '%PDF')) {
            return [];
        }
        $file = 'parcel-labels/'.$parcel->uid.'.pdf';

        return rescue(static fn (): bool => Storage::disk('local')->put($file, $pdf), false) ? ['label_file' => $file] : [];
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ($parcels as $p) {
            $r = $this->withToken($account, fn (string $t): Response => $this->api($account, $t)->get('/in/transportation/tracking/v1/shipment', ['handler' => 'tnt', 'loginid' => $account->key('login_id'), 'numbers' => $p->awb, 'format' => 'json',
                'lickey' => $account->key('tracking_key') ?: $account->key('licence_key'), 'scan' => 1, 'action' => 'custawbquery', 'verno' => '1.3', 'awb' => 'awb']));
            $d = self::many($r->json('ShipmentData.Shipment'))[0] ?? null;
            if (! is_array($d)) {
                continue;
            }
            $scans = [];
            foreach (self::many($d['Scans']['ScanDetail'] ?? $d['Scans'] ?? []) as $s) {
                $s = $s['ScanDetail'] ?? $s;
                array_push($scans, ...self::scan(trim(($s['ScanDate'] ?? '').' '.($s['ScanTime'] ?? '')), $s['Scan'] ?? null, $s['ScannedLocation'] ?? null, null, 'd-M-Y H:i'));
            }
            $words = self::words($d['Status'] ?? '') ?: (collect($scans)->sortByDesc(static fn (Scan $s): int => $s->at->getTimestamp())->first()->title ?? '');
            $state = self::state($words) ?? match (strtoupper((string) ($d['StatusType'] ?? ''))) {
                'DL' => S::DELIVERED, 'RT' => S::RETURNING, 'IT' => S::IN_TRANSIT, 'UD' => S::UNDELIVERED, default => null,
            };
            if ($words !== '' || $scans !== []) {
                $out[(string) $p->awb] = new Tracking($state, $words, $scans, self::day($d['ExpectedDeliveryDate'] ?? null));
            }
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($account, $t)->post('/in/transportation/waybill/v1/CancelWaybill', ['Request' => ['AWBNo' => $parcel->awb], 'Profile' => $this->profile($account)]), true);
        if ($r->json('CancelWaybillResult.IsError') !== false) {
            throw CourierFailed::refused('Blue Dart did not cancel it'.$this->because(self::words(array_column(self::many($r->json('CancelWaybillResult.Status')), 'StatusInformation')) ?: $this->reason($r)));
        }
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $file = $parcel->ref('label_file');

        return new Label(pdf: $file !== '' ? Storage::disk('local')->get($file) : null);
    }
}
