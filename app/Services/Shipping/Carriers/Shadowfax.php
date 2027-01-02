<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Shadowfax, marketplace orders. After half an hour the same order number would make a second parcel there, so the
 * tracking number is fetched first and sent along: after an unclear answer we look for that number.
 */
final class Shadowfax extends HttpCarrier
{
    private const BOOKED = ['new', 'assigned_for_pickup', 'assigned_for_seller_pickup', 'ofp', 'pickup_not_contactable', 'pickup_on_hold'];

    protected function name(): string
    {
        return 'Shadowfax';
    }

    private function api(CourierAccount $a): PendingRequest
    {
        return $this->http()->baseUrl($a->isTest() ? 'https://dale.staging.shadowfax.in/api' : 'https://dale.shadowfax.in/api')->withHeaders(['Authorization' => 'Token '.$a->key('token')]);
    }

    public function check(CourierAccount $account): void
    {
        $this->ask(fn (): Response => $this->api($account)->get('/v1/clients/serviceability/', ['service' => 'customer_delivery', 'pincodes' => $account->pickup('pincode') ?: '110001']));
    }

    public function serves(CourierAccount $account, string $pincode, bool $cod): ?bool
    {
        $r = $this->ask(fn (): Response => $this->api($account)->get('/v1/clients/serviceability/', ['service' => 'customer_delivery', 'pincodes' => $pincode]));
        foreach (self::many($r->json('data') ?? $r->json()) as $row) {
            if ((string) ($row['code'] ?? '') === $pincode) {
                return ! empty($row['services']);
            }
        }

        return false;
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        $awb = $parcel->ref('awb');
        if ($awb === '') {
            $r = $this->ask(fn (): Response => $this->api($account)->post('/v3/clients/generate_marketplace_awb/', ['count' => 1]));
            $awb = (string) (self::many($r->json('awb_numbers') ?? $r->json('data.awb_numbers'))[0] ?? '');
            if ($awb === '') {
                throw CourierFailed::refused('Shadowfax gave no tracking number'.$this->because($this->reason($r)));
            }
            $parcel->remember(['awb' => $awb]);
        }
        $from = ['name' => $account->pickup('name'), 'contact' => $account->pickup('phone'), 'address_line_1' => $account->pickup('address'), 'city' => $account->pickup('city'), 'state' => $account->pickup('state'), 'pincode' => (int) $account->pickup('pincode')];
        $r = $this->send(fn (): Response => $this->api($account)->post('/v3/clients/orders/', [
            'order_details' => array_filter(['client_order_id' => $c->reference, 'awb_number' => $awb, 'actual_weight' => $c->grams, 'volumetric_weight' => (int) round($c->length * $c->width * $c->height / 5), 'product_value' => $c->rupees($c->valueMinor),
                'payment_mode' => $c->isCod() ? 'cod' : 'prepaid', 'cod_amount' => $c->rupees($c->codMinor), 'total_amount' => $c->rupees($c->valueMinor), 'gstin_number' => $account->key('gstin')], static fn ($v): bool => $v !== ''),
            'customer_details' => ['name' => $c->name, 'contact' => $c->phone, 'address_line_1' => $c->address, 'city' => $c->city, 'state' => $c->state, 'pincode' => (int) $c->pincode],
            'pickup_details' => ['pickup_type' => 'seller'] + $from, 'return_details' => ['return_type' => 'seller'] + $from,
            'product_details' => array_map(static fn (array $i): array => array_filter(['sku_name' => $i['quantity'].' x '.$i['name'], 'sku_id' => $i['sku'], 'price' => $c->rupees($i['minor'] * $i['quantity']), 'hsn_code' => $i['hsn']], static fn ($v): bool => $v !== ''), $c->items),
        ]));
        $given = trim((string) ($r->json('data.awb_number') ?? ''));
        if (strcasecmp((string) $r->json('message'), 'Success') === 0 && $given !== '') {
            return new Booking($given, 'Shadowfax', refs: array_filter(['order' => (string) $r->json('data.id')]));
        }
        // "We have this order": with our number in the answer it is this very parcel.
        if ((string) $r->json('AWB') !== '' && (string) $r->json('COID') === $c->reference) {
            return new Booking((string) $r->json('AWB'), 'Shadowfax');
        }
        throw is_array($r->json()) ? CourierFailed::refused('Shadowfax refused it'.$this->because(self::words([$r->json('errors'), $r->json('error')]) ?: self::words($r->json('message')))) : CourierFailed::unsure('Shadowfax gave an answer we could not read.');
    }

    public function repeats(): bool
    {
        return true;
    }

    public function find(CourierAccount $account, Parcel $parcel): ?Booking
    {
        if ($parcel->ref('awb') === '') {
            return null; // the booking is only sent once there is a number
        }
        $rows = $this->rows($account, [$parcel->ref('awb')]);

        return $rows === [] ? null : new Booking($parcel->ref('awb'), 'Shadowfax');
    }

    public function batch(): int
    {
        return 50;
    }

    /** @param list<string> $awbs @return list<array<string, mixed>> */
    private function rows(CourierAccount $account, array $awbs): array
    {
        $r = $this->ask(fn (): Response => $this->api($account)->post('/v4/clients/bulk_track/', ['awb_numbers' => $awbs]));
        if (! is_array($r->json())) {
            throw CourierFailed::later('Shadowfax gave an answer we could not read.');
        }

        return array_values(array_filter(self::many($r->json('data')), static fn ($d): bool => is_array($d) && filled($d['awb_number'] ?? null) && filled($d['status'] ?? null)));
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ($this->rows($account, array_column($parcels, 'awb')) as $d) {
            $scans = [];
            foreach (self::many($d['tracking_details'] ?? []) as $t) {
                array_push($scans, ...self::scan($t['created'] ?? null, $t['status'] ?? null, $t['location'] ?? null, $t['remarks'] ?? null));
            }
            $words = (string) ($d['status_display'] ?? $d['status']);
            $out[(string) $d['awb_number']] = new Tracking($this->read((string) $d['status']) ?? self::state($words), $words, $scans);
        }

        return $out;
    }

    private function read(string $code): ?string
    {
        $code = mb_strtolower($code);

        return match (true) {
            in_array($code, ['rts_d', 'rto_d'], true) => S::RETURNED,
            str_starts_with($code, 'rts') || str_starts_with($code, 'rto') => S::RETURNING,
            in_array($code, self::BOOKED, true) => S::BOOKED,
            $code === 'picked' => S::PICKED_UP,
            str_starts_with($code, 'recd_at'), str_starts_with($code, 'in_manifest'), $code === 'assigned_for_delivery' => S::IN_TRANSIT,
            $code === 'ofd' => S::OUT,
            in_array($code, ['delivered', 'partially_delivered'], true) => S::DELIVERED,
            in_array($code, ['cid', 'nc', 'na', 'on_hold'], true) => S::UNDELIVERED,
            str_starts_with($code, 'cancelled') => S::CANCELLED,
            $code === 'lost' => S::LOST,
            default => null,
        };
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $r = $this->send(fn (): Response => $this->api($account)->post('/v3/clients/orders/cancel/', ['request_id' => $parcel->awb, 'cancel_remarks' => 'Request cancelled by the seller']));
        if (is_numeric($r->json('responseCode')) && (int) $r->json('responseCode') >= 400 || strcasecmp((string) $r->json('message'), 'Failure') === 0) {
            throw CourierFailed::refused('Shadowfax did not cancel it'.$this->because(self::words($r->json('responseMsg'))));
        }
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $url = $this->ask(fn (): Response => $this->api($account)->post('/client/generate_label/', ['awb_number' => $parcel->awb, 'file_type' => 'pdf']))->json('data.label_url');

        return new Label(is_string($url) ? $url : null);
    }
}
