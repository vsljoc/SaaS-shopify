<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** What the API classes share: one way to ask, one way to read failures, and tokens that are kept until they expire. */
abstract class HttpConnector implements Connector
{
    /** The marketplace's name in messages. */
    abstract protected function label(): string;

    protected function http(): PendingRequest
    {
        // Redirects could lead the keys somewhere else.
        return Http::timeout(25)->connectTimeout(8)->withoutRedirecting()->withUserAgent('StudioInventory/1 (Language=PHP)')->acceptJson();
    }

    /** @param callable(): Response $ask */
    protected function ask(callable $ask): Response
    {
        try {
            $response = $ask();
        } catch (ConnectionException) {
            throw ConnectorFailed::later($this->label().' could not be reached.');
        }
        if ($response->successful()) {
            return $response;
        }
        $status = $response->status();
        throw match (true) {
            $status === 401, $status === 403 => ConnectorFailed::keys($this->shutOut()),
            $status === 429 => ConnectorFailed::later($this->label().' asked us to slow down.', (int) $response->header('Retry-After')),
            $status >= 500 => ConnectorFailed::later($this->label().' has a problem at the moment (error '.$status.').'),
            $response->redirect() => ConnectorFailed::refused($this->label().' answered with a redirect. Use the final address.'),
            default => ConnectorFailed::refused($this->label().' refused the request (error '.$status.')'.$this->reason($response).'.'),
        };
    }

    protected function shutOut(): string
    {
        return $this->label().' did not accept the keys, or they lack a permission.';
    }

    /** Asks with a token; a token that stopped working early is renewed once. @param callable(string): Response $ask */
    protected function withToken(Channel $channel, callable $ask): Response
    {
        $fresh = ! $channel->access_token || ! $channel->token_expires_at || $channel->token_expires_at->subMinute()->isPast();
        try {
            return $this->ask(fn (): Response => $ask($this->token($channel, $fresh)));
        } catch (ConnectorFailed $e) {
            if ($e->why !== ConnectorFailed::KEYS || $fresh) {
                throw $e;
            }

            return $this->ask(fn (): Response => $ask($this->token($channel, true)));
        }
    }

    /** @return array{0: string, 1: int} token and its life in seconds */
    protected function newToken(Channel $channel): array
    {
        return ['', 0];
    }

    private function token(Channel $channel, bool $fresh): string
    {
        if ($fresh) {
            [$token, $seconds] = $this->newToken($channel);
            if ($token === '') {
                throw ConnectorFailed::keys($this->label().' did not give access. Check the keys.');
            }
            $channel->fill(['access_token' => $token, 'token_expires_at' => now()->addSeconds(max(60, $seconds))]);
            if ($channel->exists) {
                $channel->save();
            }
        }

        return (string) $channel->access_token;
    }

    /** A short reason from the answer, if there is one we can show. */
    protected function reason(Response $response): string
    {
        $text = $response->json('errors.0.message') ?? $response->json('errors.0.description') ?? $response->json('error.0.description') ?? $response->json('message') ?? $response->json('error_description');

        return is_string($text) && $text !== '' ? ': '.rtrim(Str::limit(strip_tags($text), 160), '.') : '';
    }

    /** "1450.50" → 145050 */
    protected static function minor(mixed $amount): int
    {
        return is_numeric($amount) ? (int) round((float) $amount * 100) : 0;
    }

    /** A price for a row of listings(); null when there is none. @return ?array{minor: int, currency: string} */
    protected static function price(mixed $amount, ?string $currency): ?array
    {
        $minor = self::minor($amount);

        return $minor > 0 && $currency ? ['minor' => $minor, 'currency' => strtoupper($currency)] : null;
    }

    /** 145050 → "1450.50" */
    protected static function decimal(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }

    protected static function utc(\DateTimeInterface $time): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $time->getTimestamp());
    }
}
