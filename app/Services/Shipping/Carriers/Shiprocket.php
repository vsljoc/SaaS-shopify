<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Shiprocket: many couriers behind one account. An order is made first and gets its courier after that, so a booking that
 * broke off goes on where it stopped: the same order number never makes a second order there.
 */
final class Shiprocket extends HttpCarrier
{
    private const STATES = [
        S::BOOKED => [1, 2, 3, 4, 5, 11, 13, 15, 19, 20, 27, 52], S::PICKED_UP => [42], S::IN_TRANSIT => [6, 18, 22, 38, 39, 48, 49, 50, 51, 54, 55, 56, 57],
        S::OUT => [17], S::UNDELIVERED => [21], S::DELIVERED => [7, 23, 26], S::CANCELLED => [8], S::RETURNING => [9, 40, 41, 46, 74, 78], S::RETURNED => [10, 14], S::LOST => [12, 24, 25, 44, 87, 93],
    ];

    protected function name(): string
    {
        return 'Shiprocket';
    }

    private function api(string $token = ''): PendingRequest
    {
        $http = $this->http()->baseUrl('https://apiv2.shiprocket.in/v1/external');

        return $token === '' ? $http : $http->withToken($token);
    }

    protected function newToken(CourierAccount $account): array
    {
        $r = $this->ask(fn (): Response => $this->api()->post('/auth/login', ['email' => $account->key('email'), 'password' => $account->key('password')]));

        return [(string) $r->json('token'), 9 * 86400];
    }

    public function check(CourierAccount $account): void
    {
        $this->token($account, true);
    }

    public function places(CourierAccount $account): array
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/settings/company/pickup'));

        return array_values(array_map(static fn (array $p): array => ['id' => (string) $p['pickup_location'], 'name' => $p['pickup_location'].', '.($p['city'] ?? ''), 'pincode' => (string) ($p['pin_code'] ?? '')],
            array_filter(self::many($r->json('data.shipping_address')), static fn ($p): bool => is_array($p) && filled($p['pickup_location'] ?? null))));
    }

    public function options(CourierAccount $account, Consignment $c): array
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/courier/serviceability/', [
            'pickup_postcode' => $account->pickup('pincode'), 'delivery_postcode' => $c->pincode, 'weight' => $c->kilos(), 'cod' => $c->isCod() ? 1 : 0, 'declared_value' => $c->rupees($c->valueMinor), 'is_return' => 0,
            'length' => $c->length, 'breadth' => $c->width, 'height' => $c->height,
        ]));
        $list = array_map(static fn (array $o): Option => new Option((string) $o['courier_company_id'], (string) $o['courier_name'], self::minor($o['rate'] ?? null), filled($o['estimated_delivery_days'] ?? null) ? $o['estimated_delivery_days'].' days' : null),
            self::many($r->json('data.available_courier_companies')));
        if ($list === []) {
            throw CourierFailed::refused('No courier of Shiprocket takes this parcel to '.$c->pincode.'.');
        }
        usort($list, static fn (Option $a, Option $b): int => $a->minor <=> $b->minor);

        return $list;
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        if ($parcel->ref('shipment') === '') {
            $this->order($account, $parcel, $c);
        }
        $shipment = (int) $parcel->ref('shipment');
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->post('/courier/assign/awb', array_filter(['shipment_id' => $shipment, 'courier_id' => $c->option === null ? null : (int) $c->option, 'is_return' => 0], static fn ($v): bool => $v !== null)), true);
        $data = (array) $r->json('response.data', []);
        $awb = trim((string) ($data['awb_code'] ?? ''));
        if ($awb === '' || (int) $r->json('awb_assign_status') !== 1) {
            $why = self::words([$data['awb_assign_error'] ?? null, $r->json('message')]);
            if (stripos($why, 'already assigned') !== false) {
                throw CourierFailed::unsure('Shiprocket has given this parcel a number already.');
            }
            // The order would stay open there without a parcel.
            rescue(fn () => $this->cancelOrder($account, $parcel), null, false);
            throw CourierFailed::refused((int) $r->json('status_code') === 350 || stripos($why, 'recharge') !== false ? 'Your Shiprocket wallet has too little money. Recharge it there, then send this again.' : 'Shiprocket found no courier for it'.$this->because($why));
        }
        $parcel->remember(['awb' => $awb]);
        $note = null;
        try {
            $this->withToken($account, fn (string $t): Response => $this->api($t)->post('/courier/generate/pickup', ['shipment_id' => [$shipment]]), true);
        } catch (CourierFailed $e) {
            $note = stripos($e->getMessage(), 'already') === false ? 'The pickup could not be ordered by itself. Order it in Shiprocket.' : null;
        }

        return new Booking($awb, (string) ($data['courier_name'] ?? '') ?: null, self::pageOf($data['courier_name'] ?? null, $awb), note: $note);
    }

    private function order(CourierAccount $account, Parcel $parcel, Consignment $c): void
    {
        $names = explode(' ', trim($c->name), 2);
        $items = [];
        foreach ($c->items as $i => $item) {
            // Two lines may not share an SKU there.
            $items[] = array_filter(['name' => mb_substr($item['name'], 0, 200), 'sku' => mb_substr($item['sku'] !== '' ? $item['sku'] : 'ITEM', 0, 44).'-'.($i + 1), 'units' => $item['quantity'], 'selling_price' => $c->rupees($item['minor']), 'hsn' => $item['hsn']], static fn ($v): bool => $v !== '');
        }
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->post('/orders/create/adhoc', [
            'order_id' => $c->reference, 'order_date' => $c->orderedAt->setTimezone(self::ZONE)->format('Y-m-d H:i'), 'pickup_location' => (string) $account->setting('place'),
            'billing_customer_name' => $names[0], 'billing_last_name' => $names[1] ?? '', 'billing_address' => mb_substr($c->address, 0, 190), 'billing_city' => mb_substr($c->city, 0, 30), 'billing_pincode' => $c->pincode,
            'billing_state' => $c->state, 'billing_country' => 'India', 'billing_email' => $c->email, 'billing_phone' => $c->phone, 'shipping_is_billing' => true, 'order_items' => $items,
            'payment_method' => $c->isCod() ? 'COD' : 'Prepaid', 'sub_total' => $c->rupees($c->valueMinor), 'length' => $c->length, 'breadth' => $c->width, 'height' => $c->height, 'weight' => $c->kilos(),
        ]), true);
        if (! $r->json('shipment_id')) {
            throw CourierFailed::refused('Shiprocket refused the order'.$this->because($this->reason($r)));
        }
        $parcel->remember(['order' => (string) $r->json('order_id'), 'shipment' => (string) $r->json('shipment_id')]);
    }

    public function repeats(): bool
    {
        return true;
    }

    public function find(CourierAccount $account, Parcel $parcel): ?Booking
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/orders', ['search' => $parcel->reference]));
        foreach (self::many($r->json('data')) as $order) {
            if (($order['channel_order_id'] ?? null) !== $parcel->reference) {
                continue;
            }
            $shipment = self::many($order['shipments'] ?? [])[0] ?? [];
            $parcel->remember(array_filter(['order' => (string) ($order['id'] ?? ''), 'shipment' => (string) ($shipment['id'] ?? '')]));
            $awb = trim((string) ($shipment['awb'] ?? ''));

            return $awb === '' ? null : new Booking($awb, (string) ($shipment['courier'] ?? '') ?: null, self::pageOf($shipment['courier'] ?? null, $awb));
        }

        return null;
    }

    public function batch(): int
    {
        return 50;
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->post('/courier/track/awbs', ['awbs' => array_column($parcels, 'awb')]));
        $out = [];
        foreach ((array) $r->json() as $awb => $row) {
            $d = is_array($row) ? ($row['tracking_data'] ?? null) : null;
            if (! is_array($d) || ! isset($d['shipment_status']) && empty($d['shipment_track_activities'])) {
                continue;
            }
            $scans = [];
            foreach (self::many($d['shipment_track_activities'] ?? []) as $a) {
                array_push($scans, ...self::scan($a['date'] ?? null, filled($a['sr-status-label'] ?? null) && $a['sr-status-label'] !== 'NA' ? $a['sr-status-label'] : ($a['activity'] ?? null), $a['location'] ?? null, $a['activity'] ?? null));
            }
            $words = self::words($d['shipment_track'][0]['current_status'] ?? '');
            $out[(string) $awb] = new Tracking($this->read((int) ($d['shipment_status'] ?? 0)) ?? self::state($words), $words, $scans, self::day($d['etd'] ?? null), is_string($d['track_url'] ?? null) ? $d['track_url'] : null);
        }

        return $out;
    }

    private function read(int $id): ?string
    {
        foreach (self::STATES as $state => $ids) {
            if (in_array($id, $ids, true)) {
                return $state;
            }
        }

        return null;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $this->cancelOrder($account, $parcel);
    }

    private function cancelOrder(CourierAccount $account, Parcel $parcel): void
    {
        $order = $parcel->ref('order');
        $this->withToken($account, fn (string $t): Response => $order !== ''
            ? $this->api($t)->post('/orders/cancel', ['ids' => [(int) $order]]) : $this->api($t)->post('/orders/cancel/shipment/awbs', ['awbs' => [$parcel->awb]]), true);
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $shipment = $parcel->ref('shipment');
        if ($shipment === '') {
            return new Label;
        }
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->post('/courier/generate/label', ['shipment_id' => [(int) $shipment]]));

        return new Label(is_string($r->json('label_url')) ? $r->json('label_url') : null);
    }
}
