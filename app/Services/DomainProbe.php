<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Looks a name up on the internet. In a class of its own so that tests don't.
 * Null means that no name server answered, which says nothing about the name; an empty list means there is no such record.
 */
class DomainProbe
{
    /** @return list<string>|null */
    public function txt(string $name): ?array
    {
        $found = @dns_get_record($name, DNS_TXT);

        return $found === false ? null : array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['txt'] ?? ''), $found)));
    }

    /** Where the name leads to. @return list<string>|null */
    public function addresses(string $name): ?array
    {
        $four = @dns_get_record($name, DNS_A);
        $six = @dns_get_record($name, DNS_AAAA);
        $found = array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['ip'] ?? $r['ipv6'] ?? ''), array_merge($four ?: [], $six ?: []))));

        return $found === [] && ($four === false || $six === false) ? null : $found;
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
