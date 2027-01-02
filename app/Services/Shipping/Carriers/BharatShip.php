<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Platform\CourierCatalog;
use App\Services\Shipping\OwnCourier;
use App\Shipping\ParcelStates as S;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * BharatShip: the platform's own courier account, used by every store. Its sign-in is kept by OwnCourier, never with a
 * store; a store only has its pickup address, which is registered there. It has no search, so a booking without a clear
 * answer is settled by the platform owner.
 */
final class BharatShip extends HttpCarrier
{
    private const URL = 'https://app.bharatship.com/api';

    /** From this value on the law wants an e-way bill, which we don't make. */
    private const EWAY_MINOR = 5000000;

    /** 7 is "RTO" without saying how far: see track(). */
    private const STATES = [
        1 => S::BOOKED, 2 => S::BOOKED, 3 => S::PICKED_UP, 4 => S::IN_TRANSIT, 5 => S::DELIVERED, 6 => S::CANCELLED, 7 => S::RETURNING, 10 => S::BOOKED, 11 => S::UNDELIVERED, 12 => S::RETURNING, 13 => S::RETURNING, 14 => S::RETURNING,
        15 => S::LOST, 16 => S::BOOKED, 17 => S::BOOKED, 19 => S::RETURNING, 20 => S::IN_TRANSIT, 21 => S::BOOKED, 22 => S::OUT, 23 => S::RETURNING, 26 => S::BOOKED, 27 => S::BOOKED, 28 => S::BOOKED,
    ];

    private const WORDS = [
        1 => 'Booked', 2 => 'Manifested', 3 => 'Picked up', 4 => 'In transit', 5 => 'Delivered', 6 => 'Cancelled', 7 => 'Return to origin', 8 => 'Failed', 10 => 'Pickup pending', 11 => 'Not delivered', 12 => 'Return in transit', 13 => 'Return pending',
        14 => 'Return dispatched', 15 => 'Lost', 16 => 'Out for pickup', 17 => 'In process', 19 => 'Return to seller', 20 => 'Dispatched', 21 => 'Not picked up', 22 => 'Out for delivery', 23 => 'Return out for delivery', 26 => 'Pickup created', 27 => 'Pickup not done', 28 => 'Draft order',
    ];

    public function __construct(private readonly OwnCourier $own) {}

    protected function name(): string
    {
        return 'BharatShip';
    }

    /** A token for these sign-in details. Throws KEYS when they are wrong. */
    public function signIn(string $email, string $password): string
    {
        $token = $this->ask(fn (): Response => $this->http()->post(self::URL.'/authToken', ['email' => $email, 'password' => $password]))->json('token');

        return is_string($token) && $token !== '' ? $token : throw CourierFailed::keys('BharatShip did not accept the sign-in details.');
    }

    private function call(string $method, string $path, array $data = [], bool $changes = false): Response
    {
        $ask = fn (string $token): Response => $this->ask(fn (): Response => $this->api($token)->{$method}($path, $data), $changes);
        $token = $this->own->token();
        try {
            $r = $ask($token ?? $this->renew());
        } catch (CourierFailed $e) {
            if ($e->why !== CourierFailed::KEYS || $token === null) {
                throw $e;
            }
            $r = $ask($this->renew());
        }
        if ($r->json('status') !== true) {
            throw ! is_array($r->json()) && $changes ? CourierFailed::unsure('BharatShip gave an answer we could not read.') : CourierFailed::refused('BharatShip refused it'.$this->because($this->reason($r)));
        }

        return $r;
    }

    private function api(string $token): PendingRequest
    {
        return $this->http()->baseUrl(self::URL.'/v1')->withToken($token);
    }

    private function renew(): string
    {
        $login = $this->own->login() ?? throw CourierFailed::keys('BharatShip is not set up yet.');
        try {
            $token = $this->signIn($login['email'], $login['password']);
        } catch (CourierFailed $e) {
            $e->why === CourierFailed::KEYS && $this->own->broken();
            throw $e;
        }
        $this->own->keepToken($token);

        return $token;
    }

    /** "errors" says which field it is; "message" is only "Validation error" then. */
    protected function reason(Response $r): string
    {
        return self::words($r->json('errors')) ?: parent::reason($r);
    }

    public function check(CourierAccount $account): void
    {
        $this->own->token() ?? $this->renew();
    }

    /** Registers the store's pickup address and returns its number there. Their list does not show the number, so we keep it. */
    public function register(CourierAccount $account, string $store): string
    {
        $name = mb_substr(trim((string) preg_replace('/[^A-Za-z0-9 ]/', '', $store)), 0, 12);
        $id = $this->call('post', '/create-warehouse', [
            'warehouse_name' => trim($name.'-'.bin2hex(random_bytes(3)), '-'), 'warehouse_type' => 'Warehouse', 'pincode' => $account->pickup('pincode'),
            'address' => $account->pickup('address').', '.$account->pickup('city').', '.$account->pickup('state'), 'number' => $account->pickup('phone'), 'name' => $account->pickup('name'),
        ])->json('warehouse_id');

        return is_scalar($id) && (string) $id !== '' ? (string) $id : throw CourierFailed::refused('BharatShip did not give the pickup address a number. Please try again.');
    }

    /**
     * What each courier behind BharatShip charges us for this parcel, cheapest first, GST included.
     *
     * @return list<array{id: string, name: string, minor: int, days: ?string}>
     */
    public function costs(CourierAccount $account, Consignment $c): array
    {
        if ($c->valueMinor >= self::EWAY_MINOR) {
            throw CourierFailed::refused('An order of ₹50,000 or more needs an e-way bill, so it can’t be sent with BharatShip from here.');
        }
        $codes = $this->codes();
        $out = [];
        $no = null;
        foreach (['surface', 'air'] as $mode) {
            try {
                $rows = self::many($this->call('post', '/rate-calculator', [
                    'source_pincode' => $account->pickup('pincode'), 'destination_pincode' => $c->pincode, 'payment_mode' => $c->isCod() ? 'COD' : 'PPD', 'express' => $mode, 'invoice_amount' => $c->rupees($c->valueMinor), 'cod_amount' => $c->rupees($c->codMinor),
                ] + $this->box($c))->json('data'));
            } catch (CourierFailed $e) {
                // One way may not go there while the other does.
                $no = $e->why === CourierFailed::REFUSED ? $e : throw $e;

                continue;
            }
            foreach ($rows as $row) {
                $name = trim((string) ($row['courier_name'] ?? ''));
                $minor = self::minor($row['total_amount'] ?? null);
                $code = $codes[self::plain($name)] ?? null;
                if ($code === null || $minor === null || $minor <= 0 || str_contains(self::plain($name), 'b2b')) {
                    continue;
                }
                $day = self::day($row['edd'] ?? null);
                $out[$code.'.'.$mode] = ['id' => $code.'.'.$mode, 'name' => CourierCatalog::veil($name).($mode === 'air' ? ' by air' : ' by road'), 'minor' => $minor, 'days' => $day === null ? null : 'about '.$day->format('j M')];
            }
        }
        $out = array_values($out);
        usort($out, static fn (array $a, array $b): int => $a['minor'] <=> $b['minor']);

        return $out ?: throw $no ?? CourierFailed::refused('No courier of BharatShip takes this parcel to '.$c->pincode.'.');
    }

    /** Prices name a courier, bookings want its code. @return array<string, string> */
    private function codes(): array
    {
        return Cache::remember('bharatship:couriers', 3600, function (): array {
            $codes = [];
            foreach (self::many($this->call('get', '/courier-list')->json('data')) as $row) {
                $code = (string) ($row['courier_code'] ?? '');
                // The code becomes part of a form value, so only plain ones.
                if (preg_match('/^[A-Za-z0-9_\-]{1,30}$/', $code) === 1) {
                    $codes[self::plain((string) ($row['courier_name'] ?? ''))] = $code;
                }
            }

            return $codes;
        });
    }

    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($name));
    }

    private function box(Consignment $c): array
    {
        return ['mps' => 'no', 'appointment' => 'no', 'insurance' => 0, 'courier_ship_type' => 1, 'no_box' => [1], 'length' => [$c->length], 'width' => [$c->width], 'height' => [$c->height], 'weight' => [$c->kilos()]];
    }

    /** The seller sees our price, never our cost. */
    public function options(CourierAccount $account, Consignment $c): array
    {
        return array_map(static fn (array $o): Option => new Option($o['id'].'.'.$o['price'], $o['name'], $o['price'], $o['days']), $this->own->offers($account, $c, $this));
    }

    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking
    {
        [$code, $mode] = explode('.', (string) $c->option, 2) + ['', ''];
        if ($code === '' || ! in_array($mode, ['air', 'surface'], true)) {
            throw CourierFailed::refused('No courier was chosen.');
        }
        $each = static fn (callable $of): array => array_map($of, $c->items);
        $r = $this->call('post', '/create-order', [
            'client_order_id' => $c->reference, 'pickup_address_id' => (string) $account->setting('place'), 'return_address_id' => 0, 'payment_mode' => $c->isCod() ? 'COD' : 'PPD', 'phone_number' => $c->phone, 'full_name' => $c->name,
            'full_address' => $c->address.', '.$c->city.', '.$c->state, 'pincode' => $c->pincode, 'consignee_emailid' => '', 'cod_amount' => $c->rupees($c->codMinor), 'total_amount' => $c->rupees($c->valueMinor), 'order_amount' => $c->rupees($c->valueMinor),
            'product_sku' => $each(static fn (array $i): string => $i['sku']), 'product_name' => $each(static fn (array $i): string => $i['name']), 'product_hsn' => $each(static fn (array $i): string => $i['hsn']), 'product_unit_type' => $each(static fn (): string => 'per_unit'),
            'product_price' => $each(static fn (array $i): string => (string) $c->rupees($i['minor'])), 'product_quantity' => $each(static fn (array $i): string => (string) $i['quantity']), 'product_tax_per' => $each(static fn (): string => '0'),
            'invoice_number' => $c->reference, 'ewaybill_no' => null, 'consignee_gst_number' => null, 'consigner_gst_number' => null, 'express' => $mode, 'courier_code' => $code, 'callback_url' => '',
        ] + $this->box($c), true);
        $awb = trim((string) $r->json('waybill'));
        if ($awb === '') {
            throw CourierFailed::unsure('BharatShip took the order but gave no tracking number.');
        }

        return new Booking($awb, $parcel->carrier, self::pageOf($parcel->carrier, $awb), null, array_filter(['order' => (string) $r->json('order_id')]));
    }

    public function track(CourierAccount $account, array $parcels): array
    {
        $out = [];
        foreach ($parcels as $p) {
            $d = (array) $this->call('post', '/tracking-order', ['awb' => $p->awb])->json('data');
            $code = (int) ($d['summary']['shipment_status'] ?? 0);
            if ($code === 0) {
                continue;
            }
            $scans = [];
            $seen = [];
            foreach (self::many($d['history'] ?? []) as $h) {
                $at = (int) ($h['shipment_status'] ?? 0);
                $seen[] = $at;
                array_push($scans, ...self::scan($h['tracking_date'] ?? null, self::WORDS[$at] ?? ($h['status_title'] ?? null), $h['location'] ?? null, $h['log_desc'] ?? null));
            }
            // "RTO" after the steps of a return is its end; alone it is its beginning.
            $state = $code === 7 && array_intersect($seen, [12, 14, 23]) !== [] ? S::RETURNED : (self::STATES[$code] ?? null);
            $out[(string) $p->awb] = new Tracking($state, self::WORDS[$code] ?? 'Status '.$code, $scans);
        }

        return $out;
    }

    public function cancel(CourierAccount $account, Parcel $parcel): void
    {
        $this->call('post', '/cancel-order', ['awb' => $parcel->awb], true);
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        $url = $this->call('post', '/order-label', ['awb' => $parcel->awb])->json('label_url');

        $none = CourierFailed::refused('BharatShip has no label for this parcel yet. Try again in a minute.');
        if (! is_string($url) || preg_match('#^https://app\.bharatship\.com/[^\s"<>]+$#i', $url) !== 1) {
            throw $none;
        }
        // Handed on as a file: the address would tell the seller who is behind our courier.
        $pdf = $this->ask(fn (): Response => $this->http()->accept('application/pdf')->get($url))->body();

        return str_starts_with($pdf, '%PDF') && strlen($pdf) <= 10 * 1024 * 1024 ? new Label(pdf: $pdf) : throw $none;
    }
}
