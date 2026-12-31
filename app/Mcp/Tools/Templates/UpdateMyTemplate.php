<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class UpdateMyTemplate extends AccountTool
{
    protected const SCOPES = ['templates:write'];

    protected string $name = 'update_my_template';

    protected string $title = 'Rename a template';

    protected string $description = 'Changes the name, description or basic look of one of the person\'s own templates.';

    public function __construct(private readonly UserTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'my_template_id' => $schema->string()->description('Id from list_my_templates.')->required(),
            'name' => $schema->string()->description('Up to 60 characters.'),
            'description' => $schema->string()->description('Up to 200 characters.'),
            'look' => $schema->string()->description('Key of a gallery template of the same kind whose look it takes. Pages and texts stay.'),
        ];
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid'], 'name' => ['sometimes', 'string', 'min:1', 'max:60'], 'description' => ['sometimes', 'string', 'max:200'], 'look' => ['sometimes', 'string', 'max:60']];
    }

    protected function run(array $input): array
    {
        $template = $this->templates->describe($this->session()->user, $input['my_template_id'], array_diff_key($input, ['my_template_id' => 1]));

        return ['my_template_id' => $template->id, 'name' => $template->name, 'description' => $template->description, 'look' => $template->look];
    }
}
