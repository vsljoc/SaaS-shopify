<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class DeleteMyTemplate extends AccountTool
{
    protected const SCOPES = ['templates:write'];

    protected string $name = 'delete_my_template';

    protected string $title = 'Delete a template';

    protected string $description = 'Deletes one of the person\'s own templates for good. Sites made with it stay as they are. Ask the person first.';

    public function __construct(private readonly UserTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return ['my_template_id' => $schema->string()->description('Id from list_my_templates.')->required()];
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid']];
    }

    protected function run(array $input): array
    {
        $this->templates->delete($this->session()->user, $input['my_template_id']);

        return ['deleted' => $input['my_template_id']];
    }
}
