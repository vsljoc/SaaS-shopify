<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Throwable;

final class CreatePage extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'create_page';

    protected string $title = 'Add a page';

    protected string $description = 'Adds a page to a site as a draft: empty, or a copy of another page, with the sections in "changes" added to it. To put it in a menu use update_design.';

    public function __construct(private readonly SitePageService $pages, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return ['site_id' => $schema->string()->description('Site id from list_sites.')->required()] + $this->pageSchema($schema, new: true)
            + ['copy_of' => $schema->integer()->description('Id of a page of the same site to start from.')] + $this->sectionSchema($schema);
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'copy_of' => ['sometimes', 'integer', 'min:1', 'max:2147483647']] + $this->pageRules(new: true) + $this->sectionRules();
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        $made = $this->pages->create($user, $site, ['title' => $input['title'], 'slug' => $input['slug'] ?? null]
            + (isset($input['copy_of']) ? ['from' => 'copy', 'copy_of' => (int) $input['copy_of']] : []));
        $id = (int) $made['page']['id'];
        try {
            [$sections] = $this->edits->sections($made['sections'], $input['changes'] ?? [], (string) $site->site_type);
            $this->pages->save($user, $site, $id, array_intersect_key($input, ['seo_title' => 1, 'seo_description' => 1]) + ['sections' => $sections]);
        } catch (Throwable $failure) {
            // All or nothing: a page that could not be filled would only be in the way.
            $this->pages->delete($user, $site, $id);
            throw $failure;
        }

        return $this->pages->show($user, $site, $id);
    }
}
