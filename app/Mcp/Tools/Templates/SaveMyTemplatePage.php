<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\Mcp\ToolProblem;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class SaveMyTemplatePage extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['templates:write'];

    protected string $name = 'save_my_template_page';

    protected string $title = 'Change a page of a template';

    protected string $description = 'Adds a page to one of the person\'s own templates, or changes one: title, address, text for search engines, and its sections by small changes (add, change, move, remove). Read it with get_template first.';

    public function __construct(private readonly UserTemplateService $templates, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'my_template_id' => $schema->string()->description('Id from list_my_templates.')->required(),
            'page' => $schema->string()->description('Address of the page to change, "home" for the home page. Left out: a new page is added, which needs a title.'),
        ] + $this->pageSchema($schema, new: false) + $this->sectionSchema($schema);
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid'], 'page' => ['sometimes', 'string', 'max:80']] + $this->pageRules(new: false) + $this->sectionRules();
    }

    protected function run(array $input): array
    {
        if (! isset($input['page']) && ! isset($input['title'])) {
            throw new ToolProblem('Give "page" to change a page, or "title" to add a new one.');
        }
        $user = $this->session()->user;
        $kind = $this->templates->find($user, $input['my_template_id'])->kind;
        $touched = [];
        [$template, $page] = $this->templates->savePage($user, $input['my_template_id'], isset($input['page']) ? ($input['page'] === 'home' ? '' : $input['page']) : null,
            array_intersect_key($input, ['title' => 1, 'slug' => 1, 'seo_title' => 1, 'seo_description' => 1]),
            ($input['changes'] ?? []) === [] ? null : function (array $sections) use ($input, $kind, &$touched): array {
                [$sections, $touched] = $this->edits->sections($sections, $input['changes'], $kind);

                return $sections;
            });

        return [
            'page' => ['page' => $page['slug'] ?: 'home'] + array_intersect_key($page, ['title' => 1, 'seo_title' => 1, 'seo_description' => 1]),
            'sections' => $this->edits->outline($page['sections']),
            'changed' => array_values(array_filter($page['sections'], static fn (array $s): bool => in_array($s['id'], $touched, true))),
            'preview' => route('mcp.templates.preview', ['id' => $template->id] + ($page['slug'] === '' ? [] : ['page' => $page['slug']])),
        ];
    }
}
