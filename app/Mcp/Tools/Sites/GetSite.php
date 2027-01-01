<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Models\Tenant;
use App\Services\SiteEditorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetSite extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['sites:read'];

    protected const SWITCH = 'design';

    protected string $name = 'get_site';

    protected string $title = 'Look at a site';

    protected string $description = 'One site: its pages with their ids and state, its design (menus, header, footer, colours, fonts) as in the draft, what links and catalogue settings can point to, and the preview address. Also tells when a new site is ready.';

    public function __construct(private readonly SiteEditorService $editor) {}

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
        $new = collect([...$this->session()->sites(), ...array_column($this->session()->platformSites(), 'site')])->first(static fn (Tenant $site): bool => $site->id === $input['site_id'] && $site->status !== 'active');
        if ($new) {
            return ['site' => ['id' => $new->id, 'name' => $new->store_name, 'status' => $new->status], 'note' => $new->status === 'provisioning'
                ? 'This site is still being set up. Try again in half a minute.' : 'This site could not be set up. The person can look at it on the "Your sites" page.'];
        }
        $site = $this->site($input);
        $state = $this->editor->state($this->session()->user, $site);
        $few = static fn (array $list): array => array_map(static fn (array|object $row): array => array_intersect_key((array) $row, ['id' => 1, 'name' => 1, 'title' => 1, 'path' => 1]), array_slice($list, 0, 200));

        return array_filter([
            'site' => ['status' => $site->status] + $state['site'],
            'pages' => $state['pages'],
            'design' => $this->designView($state['theme']),
            'design_status' => $state['theme_status'],
            'published_at' => $state['published_at'],
            'categories' => $few($state['categories']), 'collections' => $few($state['collections']), 'projects' => $few($state['projects']),
            'last_template_change' => $state['template_undo'],
            'preview' => route('sites.preview', ['tenantId' => $site->id]),
            'editor' => route('sites.editor', ['tenantId' => $site->id]),
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
