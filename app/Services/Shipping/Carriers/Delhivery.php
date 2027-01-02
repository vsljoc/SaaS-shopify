<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\Couriers;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** Delhivery One, B2C. It gives the number first, so a booking that got no answer can be looked up by it. */
final class Delhivery extends HttpCarrier
{
    protected function name(): string
    {
        return 'Delhivery';
    }

    private function api(CourierAccount $a): PendingRequest
    {
        return $this->http()->baseUrl($a->isTest() ? 'https://staging-express.delhivery.com' : 'https://track.delhivery.com')->withHeaders(['Authorization' => 'Token '.$a->key('token')]);
    }

    public function check(CourierAccount $account): void
    {
        $this->ask(fn (): Response => $this->api($account)->get('/c/api/pin-codes/json/', ['filter_codes' => $account->pickup('pincode') ?: '110001']));
    }

    public function serves(CourierAccount $account, string $pincode, bool $cod): ?bool
    {
        $pin = $this->ask(fn (): Response => $this->api($account)->get('/c/api/pin-codes/json/', ['filter_codes' => $pincode]))->json('delivery_codes.0.postal_code');

        return is_array($pin) && strtoupper((string) ($pin[$cod ? 'cod' : 'pre_paid'] ?? 'N')) === 'Y';
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        $awb = $parcel->ref('awb');
        if ($awb === '') {
            // The documentation does not show this answer, so the number is taken from wherever it stands.
            $body = $this->ask(fn (): Response => $this->api($account)->get('/waybill/api/fetch/json/', ['cl' => $account->key('client')]))->body();
            $awb = preg_match('/\b\d{9,20}\b/', $body, $m) === 1 ? $m[0] : '';
            $parcel->remember(['awb' => $awb]);
        }
        $plain = static fn (string $t): string => trim((string) preg_replace(['/[&#%;\\\\]+/', '/\s+/u'], ' ', $t));
        $shipment = array_filter([
            'name' => $plain($c->name), 'add' => $plain($c->address), 'pin' => $c->pincode, 'city' => $plain($c->city), 'state' => $plain($c->state), 'country' => 'India', 'phone' => $c->phone,
            'order' => $c->reference, 'payment_mode' => $c->isCod() ? 'COD' : 'Prepaid', 'cod_amount' => $c->isCod() ? (string) $c->rupees($c->codMinor) : null, 'total_amount' => (string) $c->rupees($c->valueMinor),
            'products_desc' => $plain($c->contents()), 'hsn_code' => $c->hsn(), 'quantity' => (string) $c->pieces(), 'weight' => (string) $c->grams,
            'shipment_length' => (string) $c->length, 'shipment_width' => (string) $c->width, 'shipment_height' => (string) $c->height,
            'shipping_mode' => $account->setting('service') === 'Express' ? 'Express' : 'Surface', 'waybill' => $awb, 'order_date' => $c->orderedAt->setTimezone(self::ZONE)->format('Y-m-d H:i:s'),
            'seller_name' => $plain($account->pickup('name')), 'seller_add' => $plain($account->pickup('address')), 'seller_inv' => $c->reference, 'seller_gst_tin' => $account->key('gstin'),
            'return_name' => $plain($account->pickup('name')), 'return_add' => $plain($account->pickup('address')), 'return_city' => $plain($account->pickup('city')), 'return_state' => $plain($account->pickup('state')),
            'return_country' => 'India', 'return_pin' => $account->pickup('pincode'), 'return_phone' => $account->pickup('phone'),
        ], static fn (?string $v): bool => $v !== null && $v !== '');
        $json = json_encode(['shipments' => [$shipment], 'pickup_location' => ['name' => (string) $account->setting('place')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $r = $this->send(fn (): Response => $this->api($account)->withBody('format=json&data='.rawurlencode($json), 'application/x-www-form-urlencoded')->post('/api/cmu/create.json'));

        $package = $r->json('packages.0');
        $given = is_array($package) ? trim((string) ($package['waybill'] ?? '')) : '';
        $why = self::words([$package['remarks'] ?? null, $r->json('rmk'), $r->json('error')]);
        if (is_array($package) && $given !== '' && strcasecmp((string) ($package['status'] ?? ''), 'Fail') !== 0) {
            return new Booking($given, 'Delhivery', Couriers::trackingUrl('delhivery', $given), refs: array_filter(['sort' => (string) ($package['sort_code'] ?? '')]));
        }
        // Their own words for both cases: it may be there already.
        if (preg_match('/duplicate|partially/i', $why) === 1) {
            throw CourierFailed::unsure('Delhivery may have this parcel already'.$this->because($why));
        }
        throw $r->json() === null ? CourierFailed::unsure('Delhivery gave an answer we could not read.') : CourierFailed::refused('Delhivery refused it'.$this->because($why));
    }

    public function repeats(): bool
    {
        return true;
    }

    public function find(CourierAccount $account, Parcel $parcel): ?Booking
    {
        $by = $parcel->ref('awb') !== '' ? ['waybill' => $parcel->ref('awb')] : ['ref_ids' => $parcel->reference];
        $said = $this->ask(fn (): Response => $this->api($account)->get('/api/v1/packages/json/', $by));
        foreach (self::many($said->json('ShipmentData')) as $row) {
            $s = $row['Shipment'] ?? [];
            if (($s['AWB'] ?? '') !== '' && ($s['ReferenceNo'] ?? '') === $parcel->reference) {
                return new Booking((string) $s['AWB'], 'Delhivery', Couriers::trackingUrl('delhivery', (string) $s['AWB']));
            }
        }
        // Without our number from before, "not found" would prove nothing.
        if ($parcel->ref('awb') === '') {
            throw CourierFailed::unsure('Delhivery does not show this parcel, and gave no number to look for.');
        }

        return null;
    }

    public function batch(): int
    {
        return 30;
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $said = $this->ask(fn (): Response => $this->api($account)->get('/api/v1/packages/json/', ['waybill' => implode(',', array_column($parcels, 'awb'))]));
        $out = [];
        foreach (self::many($said->json('ShipmentData')) as $row) {
            $s = $row['Shipment'] ?? [];
            $now = $s['Status'] ?? [];
            if (($s['AWB'] ?? '') === '') {
                continue;
            }
            $scans = [];
            foreach (self::many($s['Scans'] ?? []) as $scan) {
                $d = $scan['ScanDetail'] ?? [];
                array_push($scans, ...self::scan($d['ScanDateTime'] ?? $d['StatusDateTime'] ?? null, $d['Scan'] ?? null, $d['ScannedLocation'] ?? null, $d['Instructions'] ?? null));
            }
            $out[(string) $s['AWB']] = new Tracking($this->read((string) ($now['StatusType'] ?? ''), (string) ($now['Status'] ?? '')),
                self::words([$now['Status'] ?? '', $now['Instructions'] ?? '']), $scans, self::day($s['ExpectedDeliveryDate'] ?? null));
        }

        return $out;
    }

    private function read(string $type, string $status): ?string
    {
        $status = mb_strtolower($status);

        return match (true) {
            str_contains($status, 'lost') => S::LOST,
            $type === 'DL' => $status === 'delivered' ? S::DELIVERED : S::RETURNED,
            $type === 'RT' => S::RETURNING,
            $type === 'CN', str_contains($status, 'cancel') => S::CANCELLED,
            in_array($status, ['manifested', 'not picked', 'open', 'scheduled'], true) => S::BOOKED,
            $status === 'dispatched' => S::OUT,
            in_array($status, ['in transit', 'pending'], true) => S::IN_TRANSIT,
            default => self::state($status),
        };
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $r = $this->send(fn (): Response => $this->api($account)->post('/api/p/edit', ['waybill' => $parcel->awb, 'cancellation' => 'true']));
        $no = $r->json('status') === false || strcasecmp((string) $r->json('status'), 'false') === 0 || strcasecmp((string) $r->json('status'), 'Failure') === 0 || $r->json('error');
        if ($no) {
            throw CourierFailed::refused('Delhivery did not cancel it'.$this->because(self::words([$r->json('remark'), $r->json('error')])));
        }
    }
}
