<?php

declare(strict_types=1);

namespace App\Services;

/** Looks a name up on the internet. In a class of its own so that tests don't. */
class DomainProbe
{
    /** @return list<string> */
    public function txt(string $name): array
    {
        return array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['txt'] ?? ''), @dns_get_record($name, DNS_TXT) ?: [])));
    }

    /** Where the name leads to. @return list<string> */
    public function addresses(string $name): array
    {
        return array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['ip'] ?? $r['ipv6'] ?? ''), array_merge(@dns_get_record($name, DNS_A) ?: [], @dns_get_record($name, DNS_AAAA) ?: []))));
    }

    /** Whether the name answers with a certificate browsers accept. Asked only for names that lead to this very server. */
    public function secure(string $name): bool
    {
        $line = @stream_socket_client('ssl://'.$name.':443', $code, $why, 5, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $name, 'SNI_enabled' => true]]));
        if ($line === false) {
            return false;
        }
        fclose($line);

        return true;
    }
}
