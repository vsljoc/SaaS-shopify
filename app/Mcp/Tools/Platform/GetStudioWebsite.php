<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Platform;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\McpKeys;
use App\Services\OwnSite;
use App\Services\SiteEditorService;

final class GetStudioWebsite extends AccountTool
{
    protected const SCOPES = [McpKeys::PLATFORM];

    protected string $name = 'get_studio_website';

    protected string $title = 'Look at the platform\'s own website';

    protected string $description = 'The platform\'s own website: its sales, offer and landing pages on the platform\'s own address. Returns its site_id for the page tools, its pages with what is a draft and what is live, and whether its home page is the one visitors see. You can only save drafts here; a person publishes them.';

    public function __construct(private readonly OwnSite $own, private readonly SiteEditorService $editor) {}

    protected function rules(): array
    {
        return [];
    }

    protected function run(array $input): array
    {
        $site = $this->own->site();
        if ($site === null) {
            return ['exists' => false, 'note' => 'The website is not set up yet. Call set_up_studio_website, then look again in half a minute.'];
        }
        if ($site->status !== 'active') {
            return ['exists' => true, 'site_id' => $site->id, 'status' => $site->status, 'note' => $site->status === 'provisioning'
                ? 'It is still being set up. Try again in half a minute.' : 'It could not be set up. A person can try again under Platform → Website.'];
        }
        $pages = array_map(fn (array $page): array => ['id' => $page['id'], 'title' => $page['title'], 'kind' => $page['kind'], 'status' => $page['status'],
            'address' => $this->own->url((string) $page['slug']), 'preview' => $page['preview_url']], $this->editor->state($this->session()->user, $site)['pages']);

        return [
            'exists' => true, 'site_id' => $site->id, 'status' => 'active', 'pages' => $pages,
            'home_page_is_shown' => $this->own->homeIsOn(),
            'review' => route('platform.website'),
            'note' => 'Status "draft" was never live, "changed" has a draft that differs from the live page, "live" is what visitors see. '
                .'Every page but the home page answers at its address once a person publishes it. The home page replaces the built-in one only when a person switches that on. '
                .'For search engines give every page a seo_title (up to 70 characters) and a seo_description (up to 160), one main heading, and a picture with a description near the top: it becomes the picture of shared links.',
        ];
    }
}
