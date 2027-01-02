<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** Ekart Elite, B2C. Written from a public copy of its API description: try it with a real account before customers use it. */
final class Ekart extends HttpCarrier
{
    protected function name(): string
    {
        return 'Ekart';
    }

    private function api(string $token = ''): PendingRequest
    {
        $http = $this->http()->baseUrl('https://app.elite.ekartlogistics.in');

        return $token === '' ? $http : $http->withToken($token);
    }

    protected function newToken(CourierAccount $account): array
    {
        $r = $this->ask(fn (): Response => $this->api()->post('/integrations/v2/auth/token/'.rawurlencode($account->key('client_id')), ['username' => $account->key('username'), 'password' => $account->key('password')]));

        return [(string) $r->json('access_token'), (int) ($r->json('expires_in') ?: 3600)];
    }

    public function check(CourierAccount $account): void
    {
        $this->token($account, true);
    }

    public function places(CourierAccount $account): array
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/api/v2/addresses'));

        return array_values(array_map(static fn (array $p): array => ['id' => (string) $p['alias'], 'name' => trim($p['alias'].', '.($p['city'] ?? ''), ', '), 'pincode' => (string) ($p['pincode'] ?? $p['pin'] ?? '')],
            array_filter(self::many($r->json('data') ?? $r->json()), static fn ($p): bool => is_array($p) && filled($p['alias'] ?? null))));
    }

    public function serves(CourierAccount $account, string $pincode, bool $cod): ?bool
    {
        $d = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/api/v2/serviceability/'.$pincode))->json('details');

        return is_array($d) && ($d['forward_drop'] ?? false) && (! $cod || ($d['cod'] ?? false));
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        if ($c->codMinor > 4999900) {
            throw CourierFailed::refused('Ekart collects at most ₹49,999 in cash.');
        }
        $place = ['name' => (string) $account->setting('place')];
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->put('/api/v1/package/create', [
            'seller_name' => $account->pickup('name'), 'seller_address' => $account->pickup('address').', '.$account->pickup('city').' '.$account->pickup('pincode'), 'seller_gst_tin' => $account->key('gstin'), 'seller_gst_amount' => 0, 'consignee_gst_amount' => 0, 'integrated_gst_amount' => 0,
            'order_number' => $c->reference, 'invoice_number' => $c->reference, 'invoice_date' => $c->orderedAt->setTimezone(self::ZONE)->format('Y-m-d'), 'consignee_name' => $c->name, 'consignee_alternate_phone' => $c->phone,
            'payment_mode' => $c->isCod() ? 'COD' : 'Prepaid', 'category_of_goods' => 'General', 'products_desc' => $c->contents(), 'total_amount' => max(1, $c->rupees($c->valueMinor)), 'tax_value' => 0, 'taxable_amount' => max(1, $c->rupees($c->valueMinor)),
            'commodity_value' => (string) $c->rupees($c->valueMinor), 'cod_amount' => $c->rupees($c->codMinor), 'quantity' => $c->pieces(), 'weight' => $c->grams, 'length' => $c->length, 'height' => $c->height, 'width' => $c->width,
            'drop_location' => ['location_type' => 'Home', 'address' => $c->address, 'city' => $c->city, 'state' => $c->state, 'country' => 'India', 'name' => $c->name, 'phone' => (int) $c->phone, 'pin' => (int) $c->pincode],
            'pickup_location' => $place, 'return_location' => $place,
        ]), true);
        $id = trim((string) $r->json('tracking_id'));
        if ($id === '' || $r->json('status') === false) {
            throw is_array($r->json()) ? CourierFailed::refused('Ekart refused it'.$this->because(self::words($r->json('remark')) ?: $this->reason($r))) : CourierFailed::unsure('Ekart gave an answer we could not read.');
        }

        return new Booking($id, (string) ($r->json('vendor') ?: 'Ekart'), 'https://app.elite.ekartlogistics.in/track/'.rawurlencode($id), refs: array_filter(['carrier_awb' => (string) $r->json('barcodes.wbn')]));
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ($parcels as $p) {
            $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->get('/api/v1/track/'.rawurlencode((string) $p->awb)));
            $d = $r->json('track');
            if (! is_array($d) || blank($d['status'] ?? null)) {
                continue;
            }
            $scans = [];
            foreach (self::many($d['details'] ?? []) as $s) {
                array_push($scans, ...self::scan($s['ctime'] ?? null, $s['status'] ?? null, $s['location'] ?? null, $s['desc'] ?? null));
            }
            $edd = self::at($r->json('edd'));
            $out[(string) $p->awb] = new Tracking(self::state((string) $d['status']), self::words([$d['status'], $d['ndrStatus'] ?? '']), $scans !== [] ? $scans : self::scan($d['ctime'] ?? null, $d['status'], $d['location'] ?? null, $d['desc'] ?? null), is_numeric($r->json('edd')) ? \Carbon\CarbonImmutable::createFromTimestampMs((int) $r->json('edd'))->setTimezone(self::ZONE)->startOfDay() : $edd);
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $r = $this->withToken($account, fn (string $t): Response => $this->api($t)->delete('/api/v1/package/cancel?'.http_build_query(['tracking_id' => $parcel->awb])), true);
        $row = self::many($r->json('data'))[0] ?? $r->json();
        if (is_array($row) && ($row['status'] ?? true) === false) {
            throw CourierFailed::refused('Ekart did not cancel it'.$this->because(self::words($row['remark'] ?? '')));
        }
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $body = $this->withToken($account, fn (string $t): Response => $this->api($t)->accept('application/pdf')->post('/api/v1/package/label', ['ids' => [$parcel->awb]]))->body();

        return new Label(pdf: str_starts_with($body, '%PDF') ? $body : null);
    }
}
