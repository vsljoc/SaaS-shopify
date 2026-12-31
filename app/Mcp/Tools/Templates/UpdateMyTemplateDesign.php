<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class UpdateMyTemplateDesign extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['templates:write'];

    protected string $name = 'update_my_template_design';

    protected string $title = 'Change the design of a template';

    protected string $description = 'Changes what every page of one of the person\'s own templates shares: colours, fonts, menus, header, footer and announcement.';

    public function __construct(private readonly UserTemplateService $templates, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return ['my_template_id' => $schema->string()->description('Id from list_my_templates.')->required()] + $this->designSchema($schema);
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid']] + $this->designRules();
    }

    protected function run(array $input): array
    {
        $template = $this->templates->saveDesign($this->session()->user, $input['my_template_id'], fn (array $theme): array => $this->edits->design($theme, $this->designInput($input)));

        return ['design' => ['look' => $template->look] + $this->designView($template->preset['theme']), 'preview' => route('mcp.templates.preview', ['id' => $template->id])];
    }
}
