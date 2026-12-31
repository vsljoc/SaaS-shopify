<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\SiteTemplateApplyService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
final class UndoTemplate extends AccountTool
{
    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'undo_template';

    protected string $title = 'Take a template back';

    protected string $description = 'Puts the drafts back as they were before the last template was used on this site. Changes made to the drafts since then are lost.';

    public function __construct(private readonly SiteTemplateApplyService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return ['site_id' => $schema->string()->description('Site id from list_sites.')->required()];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string']];
    }

    protected function run(array $input): array
    {
        return ['done' => $this->templates->undo($this->session()->user, $this->site($input))];
    }
}
