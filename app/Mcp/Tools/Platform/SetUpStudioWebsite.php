<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Platform;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\McpKeys;
use App\Services\OwnSite;

final class SetUpStudioWebsite extends AccountTool
{
    protected const SCOPES = [McpKeys::PLATFORM];

    protected string $name = 'set_up_studio_website';

    protected string $title = 'Set up the platform\'s own website';

    protected string $description = 'Starts the platform\'s own website from a business template, once. Visitors see nothing of it until a person publishes it.';

    public function __construct(private readonly OwnSite $own) {}

    protected function rules(): array
    {
        return [];
    }

    protected function run(array $input): array
    {
        $site = $this->own->setUp($this->session()->user);

        return ['site_id' => $site->id, 'status' => $site->status, 'note' => 'It is being set up. Call get_studio_website in half a minute, until its status is "active".'];
    }
}
