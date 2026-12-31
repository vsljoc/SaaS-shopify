<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\SitePageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetPage extends AccountTool
{
    protected const SCOPES = ['sites:read'];

    protected const SWITCH = 'design';

    protected string $name = 'get_page';

    protected string $title = 'Look at a page';

    protected string $description = 'One page of a site with all its sections, their settings and the pictures they use, as in the draft.';

    public function __construct(private readonly SitePageService $pages) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'page_id' => $schema->integer()->description('Page id from get_site.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'page_id' => ['required', 'integer', 'min:1', 'max:2147483647']];
    }

    protected function run(array $input): array
    {
        return $this->pages->show($this->session()->user, $this->site($input), (int) $input['page_id']);
    }
}
