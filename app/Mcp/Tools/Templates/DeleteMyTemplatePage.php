<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class DeleteMyTemplatePage extends AccountTool
{
    protected const SCOPES = ['templates:write'];

    protected string $name = 'delete_my_template_page';

    protected string $title = 'Delete a page of a template';

    protected string $description = 'Deletes a page of one of the person\'s own templates. Links to it stop pointing anywhere. The home page cannot be deleted.';

    public function __construct(private readonly UserTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'my_template_id' => $schema->string()->description('Id from list_my_templates.')->required(),
            'page' => $schema->string()->description('Address of the page.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid'], 'page' => ['required', 'string', 'max:80']];
    }

    protected function run(array $input): array
    {
        $template = $this->templates->removePage($this->session()->user, $input['my_template_id'], $input['page'] === 'home' ? '' : $input['page']);

        return ['pages' => array_map(static fn (array $p): string => $p['slug'] ?: 'home', $template->preset['pages'])];
    }
}
