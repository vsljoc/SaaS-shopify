<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Platform;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\ToolProblem;
use App\Services\SiteTemplateService;
use App\Site\TemplateRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

final class CreatePlatformTemplate extends AccountTool
{
    /** New gallery templates a person can start through the connector in a day. */
    private const PER_DAY = 5;

    protected const SCOPES = [McpKeys::PLATFORM];

    protected string $name = 'create_platform_template';

    protected string $title = 'Start a new gallery template';

    protected string $description = 'Starts a new template for the gallery as a draft, with a workspace site to design it in. Customers cannot see or use it until a person releases it and shows it in the gallery.';

    public function __construct(private readonly SiteTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Name in the gallery, 3 to 60 characters.')->required(),
            'key' => $schema->string()->description('Its lasting id: lowercase letters, digits and hyphens, 3 to 40 characters, starting with a letter, such as "bakery-warm".')->required(),
            'kind' => $schema->string()->enum(['ecommerce', 'dynamic_website'])->description('Online store or website.')->required(),
            'style' => $schema->string()->enum(array_keys(TemplateRegistry::STYLES))->description('The look it starts with.')->required(),
            'based_on' => $schema->string()->description('Key of a template of the same kind to start from (list_gallery_templates). Leave out for a blank page.'),
            'description' => $schema->string()->description('One or two sentences for the gallery, up to 200 characters.'),
        ];
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'key' => ['required', 'string', 'min:3', 'max:40', 'regex:/\A[a-z][a-z0-9-]*[a-z0-9]\z/', 'not_in:create'],
            'kind' => ['required', Rule::in(['ecommerce', 'dynamic_website'])],
            'style' => ['required', Rule::in(array_keys(TemplateRegistry::STYLES))],
            'based_on' => ['sometimes', 'string', 'max:40'],
            'description' => ['sometimes', 'string', 'max:200'],
        ];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $limiter = 'mcp-new-templates:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($limiter, self::PER_DAY)) {
            throw new ToolProblem('Up to '.self::PER_DAY.' gallery templates a day can be started this way. A person can start more under Platform → Templates.');
        }
        $template = $this->templates->create($user, ['name' => trim($input['name']), 'based_on' => $input['based_on'] ?? null, 'description' => $input['description'] ?? null] + $input);
        RateLimiter::hit($limiter, 86400);

        return ['template' => ['key' => $template->key, 'name' => $template->name, 'kind' => $template->kind, 'in_gallery' => false, 'released_version' => 0,
            'workspace' => ['site_id' => (string) $template->fresh()->workspace_tenant_id, 'status' => 'provisioning']],
            'note' => 'Its workspace is being set up. Call get_site with the site_id in half a minute, until its status is "active".'];
    }
}
