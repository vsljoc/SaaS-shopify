<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Shipping\Couriers;
use App\Shipping\ParcelStates as S;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** What the couriers share: fixed addresses, one way to ask, one way to read failures, and tokens kept until they expire. */
abstract class HttpCarrier implements Carrier
{
    public const ZONE = 'Asia/Kolkata';

    abstract protected function name(): string;

    protected function http(): PendingRequest
    {
        // Redirects could lead the keys somewhere else.
        return Http::timeout(20)->connectTimeout(8)->withoutRedirecting()->withUserAgent('StudioShipping/1 (Language=PHP)')->acceptJson();
    }

    /**
     * Asks something that changes nothing at the courier, or (with $changes) something that does: then a missing or broken
     * answer is UNSURE, because the work may have been done.
     *
     * @param  callable(): Response  $ask
     */
    protected function ask(callable $ask, bool $changes = false): Response
    {
        try {
            $response = $ask();
        } catch (ConnectionException $e) {
            // Could not even connect (cURL 5, 6, 7): it never got the question.
            throw ! $changes || preg_match('/cURL error [567]\b/', $e->getMessage()) === 1
                ? CourierFailed::later($this->name().' could not be reached.') : CourierFailed::unsure($this->name().' did not answer in time.');
        }
        if ($response->successful()) {
            return $response;
        }
        $status = $response->status();
        throw match (true) {
            $status === 401, $status === 403 => CourierFailed::keys($this->name().' did not accept the keys, or they lack a permission.'),
            $status === 429 => CourierFailed::later($this->name().' asked us to slow down.', (int) $response->header('Retry-After')),
            $status >= 500, $status === 408 => $changes ? CourierFailed::unsure($this->name().' answered with an error ('.$status.').') : CourierFailed::later($this->name().' has a problem at the moment (error '.$status.').'),
            default => CourierFailed::refused($this->name().' refused it'.$this->because($this->reason($response) ?: 'error '.$status)),
        };
    }

    /** @param callable(): Response $ask */
    protected function send(callable $ask): Response
    {
        return $this->ask($ask, true);
    }

    /** With a token; one that stopped working early is renewed once. @param callable(string): Response $ask */
    protected function withToken(CourierAccount $account, callable $ask, bool $changes = false): Response
    {
        $fresh = ! $account->access_token || ! $account->token_expires_at || $account->token_expires_at->subMinutes(2)->isPast();
        try {
            $token = $this->token($account, $fresh);

            return $this->ask(fn (): Response => $ask($token), $changes);
        } catch (CourierFailed $e) {
            if ($e->why !== CourierFailed::KEYS || $fresh) {
                throw $e;
            }
            $token = $this->token($account, true);

            return $this->ask(fn (): Response => $ask($token), $changes);
        }
    }

    /** @return array{0: string, 1: int} token and its life in seconds */
    protected function newToken(CourierAccount $account): array
    {
        return ['', 0];
    }

    protected function token(CourierAccount $account, bool $fresh): string
    {
        if (! $fresh) {
            return (string) $account->access_token;
        }
        try {
            [$token, $seconds] = $this->newToken($account);
        } catch (CourierFailed $e) {
            throw $e->why === CourierFailed::REFUSED ? CourierFailed::keys($this->name().' did not accept the sign-in details.') : $e;
        }
        if ($token === '') {
            throw CourierFailed::keys($this->name().' did not accept the sign-in details.');
        }
        $account->fill(['access_token' => $token, 'token_expires_at' => now()->addSeconds(max(300, $seconds))]);
        if ($account->exists) {
            $account->save();
        }

        return $token;
    }

    protected function reason(Response $r): string
    {
        foreach (['message', 'error', 'errors', 'html_message', 'rmk', 'remark', 'responseMsg', 'description', 'error-response.0.Message', 'detail'] as $key) {
            if (($text = self::words($r->json($key))) !== '') {
                return $text;
            }
        }

        return '';
    }

    /** Any mix of texts and lists of texts, as one short text. */
    protected static function words(mixed $said): string
    {
        $all = [];
        $read = static function (mixed $v) use (&$read, &$all): void {
            is_array($v) ? array_map($read, $v) : (is_scalar($v) && ! is_bool($v) && trim((string) $v) !== '' ? $all[] = trim((string) $v) : null);
        };
        $read($said);

        return rtrim(Str::limit(strip_tags(implode(' ', array_unique($all))), 200), '. ');
    }

    protected function because(string $reason): string
    {
        return $reason === '' ? '.' : ': '.$reason.'.';
    }

    /** What couriers write in plain English, as one of our states. Null when it is not clear. */
    protected static function state(?string $words): ?string
    {
        $w = ' '.mb_strtolower(trim((string) $words)).' ';
        $has = static fn (string ...$any): bool => Str::contains($w, $any);
        $back = preg_match('/\brto\b|\breturn/', $w) === 1;

        return match (true) {
            trim($w) === '' => null,
            $has('lost', 'damage', 'destroyed', 'disposed') => S::LOST,
            $back && $has('delivered') && ! $has('undelivered', 'not delivered', 'out for') => S::RETURNED,
            $back => S::RETURNING,
            $has('undelivered', 'not delivered', 'delivery failed', 'delivery attempt', 'unable to deliver') => S::UNDELIVERED,
            $has('out for delivery', 'out-for-delivery') => S::OUT,
            $has('delivered') => S::DELIVERED,
            $has('cancel') => S::CANCELLED,
            $has('not picked', 'out for pickup', 'pickup scheduled', 'pickup pending', 'pickup awaited', 'pickup not', 'manifest', 'order placed', 'booked', 'softdata', 'data received', 'awb assigned') => S::BOOKED,
            $has('picked up', 'pickup done', 'pickup complete', 'shipment picked') => S::PICKED_UP,
            $has('transit', 'reached', 'arrived', 'received at', 'dispatched', 'departed', 'connected', 'destination', 'delayed', 'hub') => S::IN_TRANSIT,
            default => null,
        };
    }

    /** A time as couriers write it: in India unless it says otherwise. */
    protected static function at(mixed $time, ?string $form = null): ?CarbonImmutable
    {
        if ($time === null || $time === '') {
            return null;
        }
        try {
            $at = match (true) {
                is_numeric($time) && strlen((string) (int) $time) >= 12 => CarbonImmutable::createFromTimestampMs((int) $time),
                is_numeric($time) && strlen((string) (int) $time) === 10 => CarbonImmutable::createFromTimestamp((int) $time),
                $form !== null => CarbonImmutable::createFromFormat($form, (string) $time, self::ZONE) ?: null,
                default => CarbonImmutable::parse((string) $time, self::ZONE),
            };
        } catch (Throwable) {
            return null;
        }

        // A wrong clock there must not put lines into the future.
        return $at === null || $at->year < 2015 ? null : $at->utc()->min(now()->addHour());
    }

    protected static function day(mixed $time): ?CarbonImmutable
    {
        try {
            return is_string($time) && trim($time) !== '' ? CarbonImmutable::parse($time, self::ZONE)->startOfDay() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** A scan, when its time can be read. @return list<Scan> */
    protected static function scan(mixed $at, mixed $title, mixed $place = null, mixed $detail = null, ?string $form = null): array
    {
        $when = self::at($at, $form);
        $title = self::words($title);
        $detail = self::words($detail);

        return $when === null || $title === '' ? [] : [new Scan($when, $title, self::words($place) ?: null, $detail !== $title ? ($detail ?: null) : null)];
    }

    /** One thing or a list of things, always as a list. @return list<mixed> */
    protected static function many(mixed $v): array
    {
        return ! is_array($v) || $v === [] ? [] : (array_is_list($v) ? $v : [$v]);
    }

    protected static function minor(mixed $amount): ?int
    {
        return is_numeric($amount) ? (int) round((float) $amount * 100) : null;
    }

    /** The public page of the courier that carries it, from its name. */
    protected static function pageOf(?string $carrier, string $awb): ?string
    {
        $name = preg_replace('/[^a-z]/', '', mb_strtolower((string) $carrier));
        foreach (array_keys(Couriers::LIST) as $key) {
            if ($key !== 'other' && str_contains((string) $name, $key)) {
                return Couriers::trackingUrl($key, $awb);
            }
        }

        return null;
    }

    public function places(CourierAccount $account): array
    {
        return [];
    }

    public function options(CourierAccount $account, Consignment $c): array
    {
        return [];
    }

    public function serves(CourierAccount $account, string $pincode, bool $cod): ?bool
    {
        return null;
    }

    public function find(CourierAccount $account, Parcel $parcel): ?Booking
    {
        throw CourierFailed::unsure($this->name().' has no way to search for a booking.');
    }

    public function repeats(): bool
    {
        return false;
    }

    public function batch(): int
    {
        return 1;
    }

    public function label(CourierAccount $account, Parcel $parcel): Label
    {
        return new Label;
    }
}
