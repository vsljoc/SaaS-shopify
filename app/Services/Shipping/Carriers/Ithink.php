<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\Response;

/** iThink Logistics, API version 3: many couriers behind one account; every question is a POST with the keys inside. */
final class Ithink extends HttpCarrier
{
    protected function name(): string
    {
        return 'iThink Logistics';
    }

    private function call(CourierAccount $a, string $path, array $data, bool $changes = false): Response
    {
        $host = $a->isTest() ? 'https://pre-alpha.ithinklogistics.com' : ($path === 'order/track.json' ? 'https://api.ithinklogistics.com' : 'https://my.ithinklogistics.com');
        $r = $this->ask(fn (): Response => $this->http()->asJson()->post($host.'/api_v3/'.$path, ['data' => $data + ['access_token' => $a->key('access_token'), 'secret_key' => $a->key('secret_key')]]), $changes);
        if (strcasecmp((string) $r->json('status'), 'error') === 0) {
            $why = $this->reason($r);
            throw preg_match('/token|secret|credential|unauthori/i', $why) === 1 ? CourierFailed::keys('iThink Logistics did not accept the keys'.$this->because($why)) : CourierFailed::refused('iThink Logistics refused it'.$this->because($why));
        }
        if (! is_array($r->json())) {
            throw $changes ? CourierFailed::unsure('iThink Logistics gave an answer we could not read.') : CourierFailed::later('iThink Logistics gave an answer we could not read.');
        }

        return $r;
    }

    public function check(CourierAccount $account): void
    {
        $this->call($account, 'warehouse/get.json', []);
    }

    public function places(CourierAccount $account): array
    {
        return array_map(static fn (array $p): array => ['id' => (string) $p['id'], 'name' => trim(($p['company_name'] ?? '').', '.($p['address1'] ?? ''), ', '), 'pincode' => (string) ($p['pincode'] ?? '')],
            array_values(array_filter(self::many(array_values((array) $this->call($account, 'warehouse/get.json', [])->json('data', []))), static fn ($p): bool => is_array($p) && filled($p['id'] ?? null))));
    }

    public function options(CourierAccount $account, Consignment $c): array
    {
        $r = $this->call($account, 'rate/check.json', ['from_pincode' => $account->pickup('pincode'), 'to_pincode' => $c->pincode, 'shipping_length_cms' => (string) $c->length, 'shipping_width_cms' => (string) $c->width,
            'shipping_height_cms' => (string) $c->height, 'shipping_weight_kg' => (string) $c->kilos(), 'order_type' => 'forward', 'payment_method' => $c->isCod() ? 'cod' : 'prepaid', 'product_mrp' => (string) $c->rupees($c->valueMinor)]);
        $list = [];
        foreach (array_values((array) $r->json('data', [])) as $o) {
            if (is_array($o) && filled($o['logistic_name'] ?? null) && strtoupper((string) ($o[$c->isCod() ? 'cod' : 'prepaid'] ?? 'Y')) === 'Y') {
                $list[] = new Option(mb_strtolower((string) $o['logistic_name']), (string) $o['logistic_name'], self::minor($o['rate'] ?? null), filled($o['delivery_tat'] ?? null) ? $o['delivery_tat'].' days' : null);
            }
        }
        if ($list === []) {
            throw CourierFailed::refused('No courier of iThink Logistics takes this parcel to '.$c->pincode.'.');
        }
        usort($list, static fn (Option $a, Option $b): int => ($a->minor ?? PHP_INT_MAX) <=> ($b->minor ?? PHP_INT_MAX));

        return $list;
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        // It always wants the courier by name. Without a choice: the cheapest one that goes there.
        $with = $c->option ?? $this->options($account, $c)[0]->id;
        $to = ['name' => $c->name, 'add' => $c->address, 'pin' => $c->pincode, 'city' => $c->city, 'state' => $c->state, 'country' => 'India', 'phone' => $c->phone, 'email' => $c->email];
        $billing = [];
        foreach ($to as $k => $v) {
            $billing['billing_'.$k] = $v;
        }
        $place = (string) $account->setting('place');
        $r = $this->call($account, 'order/add.json', [
            'shipments' => [$to + $billing + [
                'waybill' => '', 'order' => $c->reference, 'sub_order' => '', 'order_date' => $c->orderedAt->setTimezone(self::ZONE)->format('d-m-Y'), 'total_amount' => (string) $c->rupees($c->valueMinor),
                'company_name' => '', 'add2' => '', 'add3' => '', 'alt_phone' => '', 'is_billing_same_as_shipping' => 'yes',
                'products' => array_map(static fn (array $i): array => ['product_name' => $i['name'], 'product_sku' => $i['sku'], 'product_quantity' => (string) $i['quantity'], 'product_price' => (string) $c->rupees($i['minor']),
                    'product_tax_rate' => '0', 'product_hsn_code' => $i['hsn'], 'product_discount' => '0'], $c->items),
                'shipment_length' => (string) $c->length, 'shipment_width' => (string) $c->width, 'shipment_height' => (string) $c->height, 'weight' => (string) $c->kilos(),
                'shipping_charges' => '0', 'giftwrap_charges' => '0', 'transaction_charges' => '0', 'total_discount' => '0', 'first_attemp_discount' => '0', 'cod_charges' => '0', 'advance_amount' => '0',
                'cod_amount' => (string) $c->rupees($c->codMinor), 'payment_mode' => $c->isCod() ? 'COD' : 'Prepaid', 'reseller_name' => '', 'eway_bill_number' => '', 'gst_number' => '', 'return_address_id' => $place,
            ]],
            'pickup_address_id' => $place, 'logistics' => $with, 's_type' => '', 'order_type' => 'forward',
        ], true);
        $row = array_values((array) $r->json('data', []))[0] ?? null;
        $awb = is_array($row) ? trim((string) ($row['waybill'] ?? '')) : '';
        if ($awb === '' || strcasecmp((string) ($row['status'] ?? ''), 'Success') !== 0) {
            throw CourierFailed::refused('iThink Logistics refused it'.$this->because(self::words([$row['remark'] ?? null, $r->json('html_message')])));
        }
        $name = (string) ($row['logistic_name'] ?? $with);

        return new Booking($awb, $name, filter_var($row['tracking_url'] ?? null, FILTER_VALIDATE_URL) ? $row['tracking_url'] : self::pageOf($name, $awb));
    }

    public function batch(): int
    {
        return 10;
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ((array) $this->call($account, 'order/track.json', ['awb_number_list' => implode(',', array_column($parcels, 'awb'))])->json('data', []) as $awb => $d) {
            if (! is_array($d) || blank($d['current_status'] ?? null)) {
                continue;
            }
            $scans = [];
            foreach (self::many($d['scan_details'] ?? []) as $s) {
                array_push($scans, ...self::scan($s['scan_date_time'] ?? null, $s['status'] ?? null, $s['scan_location'] ?? null, [$s['remark'] ?? '', $s['status_reason'] ?? '']));
            }
            $words = (string) $d['current_status'];
            $code = strtoupper((string) ($d['current_status_code'] ?? ''));
            $state = self::state($words) ?? match ($code) {
                'DL' => S::DELIVERED, 'CN' => S::CANCELLED, 'RT' => S::RETURNING, 'UD' => S::IN_TRANSIT, default => null,
            };
            $out[(string) $awb] = new Tracking($state, $words, $scans, self::day($d['expected_delivery_date'] ?? null));
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $row = array_values((array) $this->call($account, 'order/cancel.json', ['awb_numbers' => $parcel->awb], true)->json('data', []))[0] ?? null;
        if (is_array($row) && filled($row['status'] ?? null) && strcasecmp((string) $row['status'], 'Success') !== 0) {
            throw CourierFailed::refused('iThink Logistics did not cancel it'.$this->because(self::words($row['remark'] ?? '')));
        }
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $url = $this->call($account, 'shipping/label.json', ['awb_numbers' => $parcel->awb, 'page_size' => 'A6', 'display_cod_prepaid' => '', 'display_shipper_mobile' => '', 'display_shipper_address' => ''])->json('file_name');

        return new Label(is_string($url) ? $url : null);
    }
}
