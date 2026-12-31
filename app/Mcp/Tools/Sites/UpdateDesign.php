<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Mcp\Tools\EditsContent;
use App\Services\Mcp\ContentEdits;
use App\Services\SiteThemeService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class UpdateDesign extends AccountTool
{
    use EditsContent;

    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'update_design';

    protected string $title = 'Change the design';

    protected string $description = 'Changes the draft of what every page of a site shares: colours, fonts, menus, header, footer, announcement and the site\'s text for search engines. Visitors see it after publishing.';

    public function __construct(private readonly SiteThemeService $themes, private readonly ContentEdits $edits) {}

    public function schema(JsonSchema $schema): array
    {
        return ['site_id' => $schema->string()->description('Site id from list_sites.')->required()] + $this->designSchema($schema);
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string']] + $this->designRules();
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        $theme = $this->edits->design($this->themes->draft($user, $site), $this->designInput($input));
        // An emptied style has to be sent as such; a missing one would keep the old.
        $saved = $this->themes->save($user, $site, $theme + ['style' => []]);

        return ['design' => $this->designView($saved['theme']), 'note' => 'Saved as a draft. Visitors see it after publishing.'];
    }
}
