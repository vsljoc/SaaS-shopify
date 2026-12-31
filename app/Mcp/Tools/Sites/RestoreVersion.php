<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class RestoreVersion extends AccountTool
{
    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'restore_version';

    protected string $title = 'Restore a version';

    protected string $description = 'Copies an earlier published version of a page or of the design into its draft. What the draft holds now is lost. Visitors see it after publishing.';

    public function __construct(private readonly SitePageService $pages) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'version_id' => $schema->integer()->description('Version id from list_versions.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'version_id' => ['required', 'integer', 'min:1', 'max:2147483647']];
    }

    protected function run(array $input): array
    {
        $done = $this->pages->restore($this->session()->user, $this->site($input), (int) $input['version_id']);

        return ['restored' => array_intersect_key($done, ['target' => 1, 'page_id' => 1, 'saved_at' => 1])];
    }
}
