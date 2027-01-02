<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** DTDC: one system books, another one tracks, each with its own keys. Written from a public client: try it with a real account first. */
final class Dtdc extends HttpCarrier
{
    protected function name(): string
    {
        return 'DTDC';
    }

    private function api(CourierAccount $a): PendingRequest
    {
        return $this->http()->baseUrl($a->isTest() ? 'https://alphademodashboardapi.shipsy.io' : 'https://pxapi.dtdc.in')->withHeaders(['api-key' => $a->key('api_key')]);
    }

    private function trackingHost(CourierAccount $a): string
    {
        return $a->isTest() ? 'https://dtdcstagingapi.dtdc.com/dtdc-tracking-api/dtdc-api' : 'https://blktracksvc.dtdc.com/dtdc-api';
    }

    protected function newToken(CourierAccount $account): array
    {
        $r = $this->ask(fn (): Response => $this->http()->get($this->trackingHost($account).'/api/dtdc/authenticate', ['username' => $account->key('tracking_user'), 'password' => $account->key('tracking_password')]));
        $token = trim($r->body(), " \t\r\n\"");

        // A page or an error text is not a token.
        return [preg_match('/^[\w.:=+\/\-]{8,500}$/', $token) === 1 ? $token : '', 6 * 3600];
    }

    public function check(CourierAccount $account): void
    {
        $this->token($account, true);
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        $from = ['name' => $account->pickup('name'), 'phone' => $account->pickup('phone'), 'alternate_phone' => '', 'address_line_1' => $account->pickup('address'), 'address_line_2' => '', 'pincode' => $account->pickup('pincode'), 'city' => $account->pickup('city'), 'state' => $account->pickup('state')];
        $r = $this->send(fn (): Response => $this->api($account)->post('/api/customer/integration/consignment/softdata', ['consignments' => [[
            'customer_code' => $account->key('customer_code'), 'service_type_id' => (string) ($account->setting('service') ?: 'GROUND EXPRESS'), 'load_type' => 'NON-DOCUMENT', 'consignment_type' => 'Forward',
            'dimension_unit' => 'cm', 'length' => (string) $c->length, 'width' => (string) $c->width, 'height' => (string) $c->height, 'weight_unit' => 'kg', 'weight' => (string) $c->kilos(), 'declared_value' => (string) $c->rupees($c->valueMinor),
            'invoice_number' => $c->reference, 'invoice_date' => $c->orderedAt->setTimezone(self::ZONE)->format('d M Y'), 'num_pieces' => '1', 'origin_details' => $from, 'return_details' => $from,
            'destination_details' => ['name' => $c->name, 'phone' => $c->phone, 'alternate_phone' => '', 'address_line_1' => $c->address, 'address_line_2' => '', 'pincode' => $c->pincode, 'city' => $c->city, 'state' => $c->state],
            'customer_reference_number' => $c->reference, 'cod_collection_mode' => $c->isCod() ? 'CASH' : '', 'cod_amount' => $c->isCod() ? (string) $c->rupees($c->codMinor) : '', 'commodity_id' => $account->key('commodity_id') ?: '7', 'description' => $c->contents(249), 'reference_number' => '',
        ]]]));
        $row = self::many($r->json('data'))[0] ?? null;
        $awb = is_array($row) ? trim((string) ($row['reference_number'] ?? '')) : '';
        if ($awb === '' || ($row['success'] ?? false) !== true) {
            throw is_array($r->json()) ? CourierFailed::refused('DTDC refused it'.$this->because(self::words([$row['message'] ?? null, $row['reason'] ?? null]) ?: $this->reason($r))) : CourierFailed::unsure('DTDC gave an answer we could not read.');
        }

        return new Booking($awb, 'DTDC');
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ($parcels as $p) {
            $r = $this->withToken($account, fn (string $t): Response => $this->http()->withHeaders(['X-Access-Token' => $t])->post($this->trackingHost($account).'/rest/JSONCnTrk/getTrackDetails', ['trkType' => 'cnno', 'strcnno' => $p->awb, 'addtnlDtl' => 'Y']));
            $h = (array) $r->json('trackHeader', []);
            $scans = [];
            $last = null;
            foreach (self::many($r->json('trackDetails')) as $d) {
                $time = str_pad((string) ($d['strActionTime'] ?? '0000'), 4, '0', STR_PAD_LEFT);
                $scan = self::scan(($d['strActionDate'] ?? '').' '.$time, $d['strAction'] ?? null, $d['strOrigin'] ?? null, $d['sTrRemarks'] ?? null, 'dmY Hi');
                if ($scan !== [] && ($last === null || $scan[0]->at->gte($last[0]))) {
                    $last = [$scan[0]->at, strtoupper((string) ($d['strCode'] ?? ''))];
                }
                array_push($scans, ...$scan);
            }
            $words = self::words($h['strStatus'] ?? '');
            if ($words === '' && $scans === []) {
                continue;
            }
            $state = match ($last[1] ?? '') {
                'DLD', 'DD' => S::DELIVERED, default => self::state($words),
            };
            // A parcel on its way back is also "delivered" at the end: to the seller.
            $back = collect($scans)->contains(static fn (Scan $s): bool => preg_match('/\brto\b|\breturn/i', $s->title) === 1);
            $out[(string) $p->awb] = new Tracking($back && $state === S::DELIVERED ? S::RETURNED : $state, $words, $scans, null);
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $r = $this->send(fn (): Response => $this->api($account)->post('/api/customer/integration/consignment/cancel', ['AWBNo' => [$parcel->awb], 'customerCode' => $account->key('customer_code')]));
        if ($r->json('success') === false || strcasecmp((string) $r->json('status'), 'ERROR') === 0 || ! empty($r->json('failures'))) {
            throw CourierFailed::refused('DTDC did not cancel it'.$this->because(self::words($r->json('failures')) ?: $this->reason($r)));
        }
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $body = $this->ask(fn (): Response => $this->api($account)->accept('application/pdf')->get('/api/customer/integration/consignment/shippinglabel/stream', ['reference_number' => $parcel->awb, 'label_code' => 'SHIP_LABEL_4X6', 'label_format' => 'pdf']))->body();

        return new Label(pdf: str_starts_with($body, '%PDF') ? $body : null);
    }
}
