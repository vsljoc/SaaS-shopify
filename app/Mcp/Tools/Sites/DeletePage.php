<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class DeletePage extends AccountTool
{
    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'delete_page';

    protected string $title = 'Delete a page';

    protected string $description = 'Deletes a page for good, also from the live site. The home page cannot be deleted. Ask the person first.';

    public function __construct(private readonly SitePageService $pages) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'page_id' => $schema->integer()->description('Page id from get_site.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'page_id' => ['required', 'integer', 'min:1', 'max:2147483647']];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        $page = $this->pages->show($user, $site, (int) $input['page_id'])['page'];
        // A live page goes offline at once.
        if ($page['published_at'] !== null && ! $this->session()->can('sites:publish')) {
            throw new ToolProblem('This page is live, and you may not change what visitors see. The person can delete it in the editor.');
        }
        $this->pages->delete($user, $site, (int) $page['id']);

        return ['deleted' => ['id' => $page['id'], 'title' => $page['title']]];
    }
}
