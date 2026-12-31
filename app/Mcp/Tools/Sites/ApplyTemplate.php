<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\SiteTemplateApplyService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class ApplyTemplate extends AccountTool
{
    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'apply_template';

    protected string $title = 'Use a template on a site';

    protected string $description = 'Puts a gallery template or one of the person\'s own templates on a site that exists, as a draft. "replace": the drafts become the template\'s pages and design. "add": only its pages are added. "look": only colours, fonts and shapes. undo_template takes the last "replace" or "add" back. Ask the person before "replace".';

    public function __construct(private readonly SiteTemplateApplyService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'template' => $schema->string()->description('Key of a gallery template of the same kind.'),
            'my_template_id' => $schema->string()->description('Instead of "template": id of one of the person\'s own templates of the same kind.'),
            'mode' => $schema->string()->enum(SiteTemplateApplyService::MODES)->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'site_id' => ['required', 'string'],
            'template' => ['required_without:my_template_id', 'prohibits:my_template_id', 'string', 'max:60'],
            'my_template_id' => ['sometimes', 'uuid'],
            'mode' => ['required', Rule::in(SiteTemplateApplyService::MODES)],
        ];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        if (isset($input['my_template_id'])) {
            if (! $this->session()->can('templates:read')) {
                throw new ToolProblem('This key may not use the person\'s own templates.');
            }
            $done = $this->templates->applyOwn($user, $site, $input['my_template_id'], $input['mode']);
        } else {
            $done = $this->templates->apply($user, $site, $input['template'], $input['mode']);
        }

        return ['done' => $done, 'preview' => route('sites.preview', ['tenantId' => $site->id]), 'note' => 'Saved as drafts. Visitors see it after publishing.'];
    }
}
