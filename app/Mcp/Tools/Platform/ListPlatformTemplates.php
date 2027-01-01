<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Platform;

use App\Mcp\Tools\AccountTool;
use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Services\Mcp\McpKeys;

final class ListPlatformTemplates extends AccountTool
{
    protected const SCOPES = [McpKeys::PLATFORM];

    protected string $name = 'list_platform_templates';

    protected string $title = 'List the gallery templates you can design';

    protected string $description = 'Every template of the gallery with its workspace: the site in which it is designed. Use the workspace\'s site_id with the page tools. You can only save drafts; a person publishes the workspace and releases a version to customers.';

    protected function rules(): array
    {
        return [];
    }

    protected function run(array $input): array
    {
        $templates = SiteTemplate::query()->orderBy('kind')->orderBy('name')->limit(300)->get();
        $sites = Tenant::query()->whereIn('id', $templates->pluck('workspace_tenant_id')->filter())->get()->keyBy('id');

        return ['templates' => $templates->map(static function (SiteTemplate $t) use ($sites): array {
            $site = $t->workspace_tenant_id ? $sites->get($t->workspace_tenant_id) : null;

            return ['key' => $t->key, 'name' => $t->name, 'kind' => $t->kind, 'in_gallery' => $t->status === 'published', 'released_version' => (int) $t->version,
                'workspace' => $site ? ['site_id' => $site->id, 'status' => $site->status] : null];
        })->all(), 'note' => 'A template without a workspace gets one with open_platform_template. "released_version" 0 was never given to customers.'];
    }
}
