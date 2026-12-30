<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\Calendar\Webhooks;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Reads the text of one public web page, for use as a knowledge source. Every address, also after a redirect, must
 * be https on a public host; the request goes to the exact address that was checked, so it can never reach our own
 * network. Scripts are not run, and pages behind a sign-in cannot be read.
 */
final class WebPageReader
{
    public const MAX_BYTES = 2097152;

    private const HOPS = 4;

    private const MIN_TEXT = 80;

    public function __construct(private Webhooks $addresses, private HtmlText $html) {}

    /** @return array{url: string, title: string, text: string} */
    public function read(string $url): array
    {
        $url = trim($url);
        // "example.com/about" and http:// both mean the secure page.
        $url = 'https://'.preg_replace('~\A(https?:)?//~i', '', $url);
        $url = strtok($url, '#') ?: $url;
        for ($hop = 0; $hop < self::HOPS; $hop++) {
            $response = $this->get($url);
            if ($response->redirect()) {
                $url = $this->next($url, (string) $response->header('Location'));

                continue;
            }
            if (! $response->successful()) {
                $this->fail('The page answered with error '.$response->status().'. Open it in a private browser window to check that everyone can see it.');
            }
            $type = strtolower((string) $response->header('Content-Type'));
            if ($type !== '' && ! str_contains($type, 'html') && ! str_starts_with($type, 'text/plain')) {
                $this->fail('This address is not a web page. Download the file and upload it here instead.');
            }
            $body = $response->body();
            if (strlen($body) > self::MAX_BYTES) {
                $this->fail('This page is larger than 2 MB. Copy the text you need and paste it instead.');
            }
            $page = str_starts_with($type, 'text/plain') ? ['title' => '', 'text' => trim($body)] : $this->html->extract($body, $type);
            if (! mb_check_encoding($page['text'], 'UTF-8') || mb_strlen($page['text']) < self::MIN_TEXT) {
                $this->fail('Almost no text was found on this page. It may load its content with scripts or need a sign-in. Copy the text and paste it instead.');
            }

            return ['url' => $url, 'title' => $page['title'], 'text' => mb_strcut($page['text'], 0, OkfDocument::MAX_BODY - 1000, 'UTF-8')];
        }
        $this->fail('This address redirects too many times. Use the final address of the page.');
    }

    private function get(string $url): Response
    {
        try {
            [$host, $ip, $port] = $this->addresses->target($url);
        } catch (ValidationException) {
            $this->fail('This page could not be reached. Use the full https:// address of a page that everyone can open.');
        }
        try {
            return Http::timeout(12)->connectTimeout(5)->withoutRedirecting()->withHeaders(['User-Agent' => 'StudioKnowledge/1', 'Accept' => 'text/html,text/plain;q=0.8'])
                ->withOptions(['decode_content' => false, 'curl' => [
                    CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip],
                    // Stops a download that grows past the limit, whatever size the server claimed.
                    CURLOPT_NOPROGRESS => false,
                    CURLOPT_PROGRESSFUNCTION => static fn ($handle, $total, $done) => $done > self::MAX_BYTES + 1024 ? 1 : 0,
                ]])->get($url);
        } catch (ConnectionException) {
            $this->fail('The page could not be read in time, or it is too large. Try again, or copy its text and paste it instead.');
        }
    }

    private function next(string $from, string $location): string
    {
        $p = parse_url($from);
        $origin = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');

        return strtok(match (true) {
            preg_match('~\Ahttps?://~i', $location) === 1 => $location,
            str_starts_with($location, '//') => $p['scheme'].':'.$location,
            str_starts_with($location, '/') => $origin.$location,
            $location !== '' => $origin.preg_replace('~[^/]*\z~', '', $p['path'] ?? '/').$location,
            default => $this->fail('This address redirects to nowhere.'),
        }, '#');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
