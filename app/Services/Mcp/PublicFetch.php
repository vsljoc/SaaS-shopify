<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Services\Calendar\Webhooks;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * One request to an address somebody else chose. Only https on port 443 of a public host, and the request goes to the
 * exact address that was checked, so it can never reach our own network. Redirects are not followed.
 */
final class PublicFetch
{
    public function __construct(private readonly Webhooks $addresses) {}

    /**
     * @throws ValidationException when the address is not allowed
     * @throws ConnectionException when it does not answer in time or sends more than $maxBytes
     */
    public function get(string $url, string $accept, int $maxBytes, int $seconds): Response
    {
        [$host, $ip, $port] = $this->addresses->target($url);
        if ($port !== 443) {
            throw ValidationException::withMessages(['url' => 'Use an https:// address without a port number.']);
        }

        return Http::timeout($seconds)->connectTimeout(5)->withoutRedirecting()->withHeaders(['User-Agent' => 'StudioFetch/1', 'Accept' => $accept])
            ->withOptions(['decode_content' => false, 'curl' => [
                CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip],
                // Stops a download that grows past the limit, whatever size the server claimed.
                CURLOPT_NOPROGRESS => false,
                CURLOPT_PROGRESSFUNCTION => static fn ($handle, $total, $done) => $done > $maxBytes + 1024 ? 1 : 0,
            ]])->get($url);
    }
}
