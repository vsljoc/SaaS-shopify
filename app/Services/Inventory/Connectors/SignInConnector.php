<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * A marketplace where the seller signs in and allows our own app to work for them (OAuth 2). A channel keeps the
 * refresh token the seller gave us; the keys of the app are the platform's (MarketplaceApps).
 */
abstract class SignInConnector extends HttpConnector
{
    public function __construct(protected readonly MarketplaceApps $apps) {}

    /** Its key in MarketplaceCatalog. */
    abstract protected function kind(): string;

    /**
     * The marketplace's own page where the seller signs in and allows access.
     *
     * @param  string  $state  comes back unchanged and proves the answer belongs to this sign-in
     * @param  string  $proof  a secret of this one sign-in that never leaves our side in the clear
     * @param  string  $back  our address the seller returns to
     */
    abstract public function signInUrl(string $state, string $proof, string $back): string;

    /**
     * Trades what came back with the seller for lasting access.
     *
     * @param  array<string, mixed>  $answer  the query of the return address
     * @return array{credentials: array<string, string>, token: string, seconds: int}
     *
     * @throws ConnectorFailed
     */
    abstract public function access(array $answer, string $proof, string $back): array;

    /**
     * Tries the keys of our app before they are saved. Not every marketplace has a way to ask.
     *
     * @param  array<string, string>  $keys
     *
     * @throws ConnectorFailed
     */
    public function tryApp(array $keys): void {}

    /** @return array<string, string> */
    protected function app(): array
    {
        return $this->apps->keys($this->kind()) ?? throw ConnectorFailed::later('The connection to '.$this->label().' is not set up here at the moment. We go on by ourselves as soon as it is.');
    }

    /** Once the keys of our app are deleted nothing is asked any more, also not with a token that would still work. */
    protected function withToken(Channel $channel, callable $ask): Response
    {
        $this->app();

        return parent::withToken($channel, $ask);
    }

    protected function shutOut(): string
    {
        return $this->label().' does not let us in any more. Sign in again.';
    }

    /**
     * Asks the address that gives tokens. It tells three things apart: our app is wrong (the platform owner has to act),
     * the seller's permission ended (they sign in again), or it is not clear (we try a few times).
     *
     * @param  callable(): Response  $ask
     */
    protected function tokens(callable $ask): Response
    {
        try {
            $answer = $ask();
        } catch (ConnectionException) {
            throw ConnectorFailed::later($this->label().' could not be reached.');
        }
        $status = $answer->status();
        if ($answer->successful() && is_string($answer->json('access_token')) && $answer->json('access_token') !== '') {
            $this->apps->accepted($this->kind());

            return $answer;
        }
        if (in_array($answer->json('error'), ['invalid_client', 'application_cannot_be_found'], true)) {
            $this->apps->refused($this->kind());
            throw ConnectorFailed::later($this->label().' does not know this platform right now. That is ours to fix: we try again by ourselves.');
        }
        throw match (true) {
            $status === 429 => ConnectorFailed::later($this->label().' asked us to slow down.', (int) $answer->header('Retry-After')),
            $status >= 500 => ConnectorFailed::later($this->label().' has a problem at the moment (error '.$status.').'),
            $status === 400, $answer->json('error') === 'invalid_grant' => ConnectorFailed::keys($this->shutOut()),
            default => ConnectorFailed::refused($this->label().' did not renew our access. If this stays, sign in again.'),
        };
    }
}
