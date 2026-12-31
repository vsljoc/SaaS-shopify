<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListVersions extends AccountTool
{
    protected const SCOPES = ['sites:read'];

    protected const SWITCH = 'design';

    protected string $name = 'list_versions';

    protected string $title = 'Published versions';

    protected string $description = 'Earlier published versions of a page, or of the design when no page is given, newest first.';

    public function __construct(private readonly SitePageService $pages) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'page_id' => $schema->integer()->description('Page id from get_site. Left out: the design.'),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'page_id' => ['sometimes', 'integer', 'min:1', 'max:2147483647']];
    }

    protected function run(array $input): array
    {
        return ['versions' => $this->pages->revisions($this->session()->user, $this->site($input), isset($input['page_id']) ? (int) $input['page_id'] : null)];
    }
}
