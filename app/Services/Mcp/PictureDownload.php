<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Fetches a picture from a public web address. Every address, also after a redirect, goes through PublicFetch. The
 * bytes are only a candidate: MediaImageProcessor decodes and re-encodes them before anything is stored.
 */
final class PictureDownload
{
    public const MAX_BYTES = 10485760;

    public const PER_HOUR = 60;

    private const HOPS = 4;

    public function __construct(private readonly PublicFetch $fetch) {}

    /** @return array{raw: string, name: string} */
    public function get(User $user, string $url): array
    {
        $limiter = 'mcp-pictures:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($limiter, self::PER_HOUR)) {
            throw new ToolProblem('Up to '.self::PER_HOUR.' pictures can be added in an hour. Try again later.');
        }
        RateLimiter::hit($limiter, 3600);
        $url = trim($url);
        for ($hop = 0; $hop < self::HOPS; $hop++) {
            $response = $this->request($url);
            if ($response->redirect()) {
                $url = $this->next($url, (string) $response->header('Location'));

                continue;
            }
            if (! $response->successful()) {
                throw new ToolProblem('The address answered with error '.$response->status().'. Use the address of a picture that everyone can open.');
            }
            $type = strtolower((string) $response->header('Content-Type'));
            $raw = $response->body();
            if (strlen($raw) > self::MAX_BYTES) {
                throw new ToolProblem('This picture is larger than 10 MB.');
            }
            if (! str_starts_with($type, 'image/') || str_contains($type, 'svg')) {
                throw new ToolProblem('This address is not a JPG, PNG or WebP picture. Use the address of the picture itself, not of the page it is on.');
            }

            return ['raw' => $raw, 'name' => basename((string) parse_url($url, PHP_URL_PATH)) ?: 'picture'];
        }
        throw new ToolProblem('This address redirects too many times.');
    }

    private function request(string $url): Response
    {
        try {
            return $this->fetch->get($url, 'image/webp,image/png,image/jpeg', self::MAX_BYTES, 20);
        } catch (ValidationException) {
            throw new ToolProblem('This picture cannot be fetched. Use a full https:// address on a public host, without a port number, up to 500 characters.');
        } catch (ConnectionException) {
            throw new ToolProblem('The picture could not be fetched in time, or it is larger than 10 MB.');
        }
    }

    private function next(string $from, string $location): string
    {
        $origin = 'https://'.parse_url($from, PHP_URL_HOST);

        return (string) strtok(match (true) {
            preg_match('~\Ahttps?://~i', $location) === 1 => $location,
            str_starts_with($location, '//') => 'https:'.$location,
            str_starts_with($location, '/') => $origin.$location,
            default => throw new ToolProblem('This address redirects to nowhere.'),
        }, '#');
    }
}
