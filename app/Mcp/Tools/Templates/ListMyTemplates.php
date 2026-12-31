<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Models\UserTemplate;
use App\Services\UserTemplateService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListMyTemplates extends AccountTool
{
    protected const SCOPES = ['templates:read'];

    protected string $name = 'list_my_templates';

    protected string $title = 'My templates';

    protected string $description = 'The templates this person made. Nobody else can see them.';

    public function __construct(private readonly UserTemplateService $templates) {}

    protected function rules(): array
    {
        return [];
    }

    protected function run(array $input): array
    {
        return ['my_templates' => $this->templates->list($this->session()->user)->map(static fn (UserTemplate $t): array => [
            'my_template_id' => $t->id, 'name' => $t->name, 'description' => $t->description, 'kind' => $t->kind, 'look' => $t->look,
            'changed_at' => $t->updated_at?->toIso8601String(), 'preview' => route('mcp.templates.preview', ['id' => $t->id]),
        ])->all(), 'limit' => UserTemplateService::MAX];
    }
}
