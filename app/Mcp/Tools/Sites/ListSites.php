<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Models\Tenant;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListSites extends AccountTool
{
    protected const SCOPES = ['sites:read', 'orders:read', 'inventory:read'];

    protected string $name = 'list_sites';

    protected string $title = 'List sites';

    protected string $description = 'The websites and online stores you can use, with the ids the other tools need.';

    protected function rules(): array
    {
        return [];
    }

    protected function run(array $input): array
    {
        $row = static fn (Tenant $site): array => [
            'id' => $site->id, 'name' => $site->store_name, 'kind' => $site->site_type, 'status' => $site->status,
            'address' => $site->publicUrl('/'), 'created_at' => $site->created_at?->toIso8601String(),
        ];
        // Only for a super admin's key with that right: drafts can be saved there, never published.
        $platform = array_map(static fn (array $found): array => $row($found['site'])
            + ['platform' => $found['kind'], 'drafts_only' => true] + ($found['template'] ? ['template' => $found['template']->key] : []), $this->session()->platformSites());

        return ['sites' => array_map($row, $this->session()->sites())] + ($platform === [] ? [] : ['platform_sites' => $platform]);
    }
}
