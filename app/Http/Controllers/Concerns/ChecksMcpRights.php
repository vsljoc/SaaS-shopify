<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Services\Mcp\McpKeys;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The fields of resources/views/mcp/partials/rights: used for a new key and for an app that signs in. */
trait ChecksMcpRights
{
    /**
     * @param  array<string, list<mixed>>  $more
     * @return array{scopes: list<string>, sites: list<string>|null, days: int, ...} sites null = all
     */
    private function rights(Request $r, array $more = []): array
    {
        $d = $r->validate($more + [
            'scopes' => ['required', 'array'], 'scopes.*' => ['string', Rule::in(array_keys(McpKeys::SCOPES))],
            'reach' => ['required', Rule::in(['all', 'some'])],
            'sites' => ['required_if:reach,some', 'array', 'max:200'], 'sites.*' => ['uuid'],
            'days' => ['required', 'integer', Rule::in(array_keys(McpKeys::DAYS))],
            // Someone at an unlocked computer must not be able to take lasting access along.
            'current_password' => ['required', 'current_password'],
        ], [
            'scopes.required' => 'Choose at least one thing it may do.', 'sites.required_if' => 'Choose one or more of your sites, or all of them.',
            'current_password.required' => 'Enter your password.', 'current_password.current_password' => 'That is not your current password.',
        ]);

        return ['sites' => $d['reach'] === 'some' ? array_values($d['sites']) : null, 'days' => (int) $d['days'], 'scopes' => array_values($d['scopes'])] + $d;
    }
}
