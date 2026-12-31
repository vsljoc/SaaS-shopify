<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\Mcp\ToolProblem;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetTemplate extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['templates:read'];

    protected string $name = 'get_template';

    protected string $title = 'Look at a template';

    protected string $description = 'A gallery template or one of the person\'s own: its pages, design and pictures. With "page", also every setting of the sections on that page.';

    public function __construct(private readonly UserTemplateService $templates, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'template' => $schema->string()->description('Key of a gallery template.'),
            'my_template_id' => $schema->string()->description('Instead of "template": id from list_my_templates.'),
            'page' => $schema->string()->description('Address of a page, "home" for the home page.'),
        ];
    }

    protected function rules(): array
    {
        return ['template' => ['required_without:my_template_id', 'prohibits:my_template_id', 'string', 'max:60'], 'my_template_id' => ['sometimes', 'uuid'], 'page' => ['sometimes', 'string', 'max:80']];
    }

    protected function run(array $input): array
    {
        if (isset($input['my_template_id'])) {
            $own = $this->templates->find($this->session()->user, $input['my_template_id']);
            $document = $own->preset;
            $about = ['my_template_id' => $own->id, 'name' => $own->name, 'description' => $own->description, 'kind' => $own->kind, 'look' => $own->look,
                'preview' => route('mcp.templates.preview', ['id' => $own->id]), 'pictures' => $this->templates->pictures($own)];
        } else {
            [$found, $document] = $this->templates->gallery($input['template']);
            $about = ['template' => $found['key'], 'name' => $found['name'], 'description' => $found['description'], 'kind' => $found['category'],
                'preview' => route('templates.preview', ['key' => $found['key']]), 'note' => 'To change it, make a copy with create_my_template.'];
        }
        $pages = array_values(array_filter($document['pages'] ?? [], 'is_array'));
        $answer = $about + [
            'pages' => array_map(fn (array $p): array => ['page' => ($p['slug'] ?? '') ?: 'home', 'title' => $p['title'] ?? '', 'sections' => $this->edits->outline($p['sections'] ?? [])], $pages),
            'design' => $this->designView(is_array($document['theme'] ?? null) ? $document['theme'] : []),
        ];
        if (isset($input['page'])) {
            $page = collect($pages)->first(static fn (array $p): bool => (($p['slug'] ?? '') ?: 'home') === $input['page']) ?? throw new ToolProblem('This template has no page "'.$input['page'].'".');
            $answer['page'] = array_diff_key($page, ['kind' => 1]);
        }

        return $answer;
    }
}
