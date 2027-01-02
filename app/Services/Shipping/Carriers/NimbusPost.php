<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** NimbusPost: many couriers behind one account. It may say no with a good HTTP status, so "status" in the answer decides. */
final class NimbusPost extends HttpCarrier
{
    private const STATES = ['PP' => S::BOOKED, 'IT' => S::IN_TRANSIT, 'EX' => S::UNDELIVERED, 'OFD' => S::OUT, 'DL' => S::DELIVERED, 'RT' => S::RETURNING, 'RT-IT' => S::RETURNING, 'RT-DL' => S::RETURNED];

    protected function name(): string
    {
        return 'NimbusPost';
    }

    private function api(string $token = ''): PendingRequest
    {
        $http = $this->http()->baseUrl('https://api.nimbuspost.com/v1');

        return $token === '' ? $http : $http->withToken($token);
    }

    protected function newToken(CourierAccount $account): array
    {
        $r = $this->ask(fn (): Response => $this->api()->post('/users/login', ['email' => $account->key('email'), 'password' => $account->key('password')]));

        return [$r->json('status') === true && is_string($r->json('data')) ? $r->json('data') : '', 2 * 3600];
    }

    private function call(CourierAccount $a, string $method, string $path, array $data = [], bool $changes = false): Response
    {
        $r = $this->withToken($a, fn (string $t): Response => $this->api($t)->{$method}($path, $data), $changes);
        if ($r->json('status') !== true) {
            throw ! is_array($r->json()) && $changes ? CourierFailed::unsure('NimbusPost gave an answer we could not read.') : CourierFailed::refused('NimbusPost refused it'.$this->because($this->reason($r)));
        }

        return $r;
    }

    public function check(CourierAccount $account): void
    {
        $this->token($account, true);
    }

    public function options(CourierAccount $account, Consignment $c): array
    {
        $r = $this->call($account, 'post', '/courier/serviceability', ['origin' => $account->pickup('pincode'), 'destination' => $c->pincode, 'payment_type' => $c->isCod() ? 'cod' : 'prepaid', 'order_amount' => $c->rupees($c->valueMinor),
            'weight' => $c->grams, 'length' => $c->length, 'breadth' => $c->width, 'height' => $c->height]);
        $list = array_map(static fn (array $o): Option => new Option((string) $o['id'], (string) $o['name'], self::minor($o['total_charges'] ?? null)), self::many($r->json('data')));
        usort($list, static fn (Option $a, Option $b): int => $a->minor <=> $b->minor);

        return $list ?: throw CourierFailed::refused('No courier of NimbusPost takes this parcel to '.$c->pincode.'.');
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        [$a1, $a2] = Consignment::lines($account->pickup('address'), 200, 2);
        $r = $this->call($account, 'post', '/shipments', [
            'order_number' => $c->reference, 'payment_type' => $c->isCod() ? 'cod' : 'prepaid', 'order_amount' => $c->rupees($c->isCod() ? $c->codMinor : $c->valueMinor), 'shipping_charges' => 0, 'discount' => 0, 'cod_charges' => 0,
            'package_weight' => $c->grams, 'package_length' => $c->length, 'package_breadth' => $c->width, 'package_height' => $c->height, 'request_auto_pickup' => 'yes',
            'consignee' => ['name' => $c->name, 'address' => $c->address, 'address_2' => '', 'city' => $c->city, 'state' => $c->state, 'pincode' => $c->pincode, 'phone' => $c->phone],
            'pickup' => ['warehouse_name' => mb_substr((string) ($account->setting('place') ?: $account->pickup('name')), 0, 20), 'name' => $account->pickup('name'), 'address' => $a1, 'address_2' => $a2, 'city' => $account->pickup('city'),
                'state' => $account->pickup('state'), 'pincode' => $account->pickup('pincode'), 'phone' => $account->pickup('phone')],
            'order_items' => array_map(static fn (array $i): array => ['name' => $i['name'], 'qty' => $i['quantity'], 'price' => $c->rupees($i['minor']), 'sku' => $i['sku']], $c->items),
        ] + ($c->option === null ? [] : ['courier_id' => $c->option]), true);
        $d = (array) $r->json('data', []);
        $awb = trim((string) ($d['awb_number'] ?? ''));
        if ($awb === '') {
            throw CourierFailed::unsure('NimbusPost took the order but gave no tracking number.');
        }

        return new Booking($awb, (string) ($d['courier_name'] ?? '') ?: null, self::pageOf($d['courier_name'] ?? null, $awb), is_string($d['label'] ?? null) ? $d['label'] : null, array_filter(['order' => (string) ($d['order_id'] ?? ''), 'shipment' => (string) ($d['shipment_id'] ?? '')]));
    }

    public function batch(): int
    {
        return 100;
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach (self::many($this->call($account, 'post', '/shipments/track/bulk', ['awb' => array_column($parcels, 'awb')])->json('data')) as $d) {
            if (! is_array($d) || blank($d['awb_number'] ?? null)) {
                continue;
            }
            $scans = [];
            $last = null;
            foreach (self::many($d['history'] ?? []) as $h) {
                $scan = self::scan($h['event_time'] ?? null, $h['message'] ?? null, $h['location'] ?? null);
                if ($scan !== [] && ($last === null || $scan[0]->at->gte($last[0]))) {
                    $last = [$scan[0]->at, strtoupper((string) ($h['status_code'] ?? ''))];
                }
                array_push($scans, ...$scan);
            }
            $words = (string) ($d['status'] ?? '');
            $out[(string) $d['awb_number']] = new Tracking(self::STATES[$last[1] ?? ''] ?? self::state($words), $words, $scans);
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $this->call($account, 'post', '/shipments/cancel', ['awb' => $parcel->awb], true);
    }
}
