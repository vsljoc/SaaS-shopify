<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\Mcp\ToolProblem;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class UpdatePage extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'update_page';

    protected string $title = 'Change a page';

    protected string $description = 'Changes a page: its sections by small changes (add, change, move, remove), which stay a draft until the site is published, and its title, address, visibility and text for search engines, which count at once when the page is already live. Read the page with get_page first.';

    public function __construct(private readonly SitePageService $pages, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'page_id' => $schema->integer()->description('Page id from get_site.')->required(),
        ] + $this->pageSchema($schema, new: false) + ['visible' => $schema->boolean()->description('Whether visitors can open the page once it is published.')] + $this->sectionSchema($schema);
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'page_id' => ['required', 'integer', 'min:1', 'max:2147483647'], 'visible' => ['sometimes', 'boolean']]
            + $this->pageRules(new: false) + $this->sectionRules();
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        $id = (int) $input['page_id'];
        $fields = array_intersect_key($input, ['title' => 1, 'slug' => 1, 'visible' => 1, 'seo_title' => 1, 'seo_description' => 1]);
        $page = $this->pages->show($user, $site, $id);
        if ($fields !== [] && $page['page']['published_at'] !== null && ! $this->session()->can('sites:publish')) {
            // These have no draft of their own: on a live page they count at once.
            throw new ToolProblem('This page is live, and its title, address, visibility and search text change for visitors at once. This key may not publish, so only its sections can be changed here.');
        }
        $touched = [];
        if (($input['changes'] ?? []) !== []) {
            [$fields['sections'], $touched] = $this->edits->sections($page['sections'], $input['changes'], (string) $site->site_type);
        }
        $this->pages->save($user, $site, $id, $fields);
        $page = $this->pages->show($user, $site, $id);

        return [
            'page' => $page['page'], 'sections' => $this->edits->outline($page['sections']),
            'changed' => array_values(array_filter($page['sections'], static fn (array $s): bool => in_array($s['id'], $touched, true))),
            'note' => 'Saved. Visitors see changed sections after publishing.',
        ];
    }
}
