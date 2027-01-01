<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class PublishSite extends AccountTool
{
    protected const SCOPES = ['sites:publish'];

    protected const SWITCH = 'design';

    protected string $name = 'publish_site';

    protected string $title = 'Publish a site';

    protected string $description = 'Puts all drafts of a site live: every changed page and the design. Only after the person has looked at the preview and said yes.';

    public function __construct(private readonly SitePageService $pages) {}

    public function schema(JsonSchema $schema): array
    {
        return ['site_id' => $schema->string()->description('Site id from list_sites.')->required()];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string']];
    }

    protected function run(array $input): array
    {
        $site = $this->site($input);
        if (! $this->session()->mayPublish($site)) {
            throw new ToolProblem('The platform\'s own website and gallery templates go live only when a person publishes them. Your changes are saved as drafts: give the person the preview address.');
        }

        return ['published' => $this->pages->publish($this->session()->user, $site), 'address' => $site->publicUrl('/')];
    }
}
