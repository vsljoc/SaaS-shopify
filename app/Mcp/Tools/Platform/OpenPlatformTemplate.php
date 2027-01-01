<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Platform;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\McpKeys;
use App\Services\SiteTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class OpenPlatformTemplate extends AccountTool
{
    protected const SCOPES = [McpKeys::PLATFORM];

    protected string $name = 'open_platform_template';

    protected string $title = 'Give a gallery template a workspace';

    protected string $description = 'Makes the workspace site of a gallery template that has none yet, filled with its current version, so you can change it as a draft. Customers keep the released version until a person releases a new one.';

    public function __construct(private readonly SiteTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return ['key' => $schema->string()->description('Template key from list_platform_templates.')->required()];
    }

    protected function rules(): array
    {
        return ['key' => ['required', 'string', 'max:40', 'regex:/\A[a-z][a-z0-9-]*\z/']];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->templates->createWorkspace($user, $this->templates->find($user, $input['key']));

        return ['workspace' => ['site_id' => $site->id, 'status' => $site->status], 'note' => 'It is being set up. Call get_site with the site_id in half a minute, until its status is "active".'];
    }
}
