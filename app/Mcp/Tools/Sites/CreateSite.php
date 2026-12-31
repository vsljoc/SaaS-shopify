<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\ToolSwitches;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Modules\Tanent\Services\TenantServiceInterface;

final class CreateSite extends AccountTool
{
    /** New sites a person can start through the connector in a day. */
    public const PER_DAY = 5;

    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'new';

    protected string $name = 'create_site';

    protected string $title = 'Create a site';

    protected string $description = 'Starts a new website or online store from a gallery template or one of the person\'s own templates. It is not published. Setting up takes about a minute; get_site tells when it is ready. Ask the person for the name and the address first.';

    public function __construct(private readonly TenantServiceInterface $sites, private readonly ToolSwitches $switches) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Name of the site, 3 to 20 characters.')->required(),
            'address' => $schema->string()->description('First part of its web address: 3 to 63 lowercase letters, numbers or hyphens.')->required(),
            'kind' => $schema->string()->enum(['ecommerce', 'dynamic_website'])->description('"ecommerce" for an online store, "dynamic_website" for a website.')->required(),
            'template' => $schema->string()->description('Key of a gallery template of this kind.'),
            'my_template_id' => $schema->string()->description('Instead of "template": id of one of the person\'s own templates of this kind.'),
        ];
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:20'],
            'address' => ['required', 'string', 'max:63'],
            'kind' => ['required', Rule::in(['ecommerce', 'dynamic_website'])],
            'template' => ['required_without:my_template_id', 'prohibits:my_template_id', 'string', 'max:60'],
            'my_template_id' => ['sometimes', 'uuid'],
        ];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        if ($this->session()->isLimited()) {
            throw new ToolProblem('You were connected for chosen sites only, so you cannot start new ones. The person can connect you again for all sites.');
        }
        if (! $user->can('provision-tenant') || ! $this->switches->on($input['kind'] === 'ecommerce' ? 'new.store' : 'new.website')) {
            throw new ToolProblem('New sites of this kind cannot be started right now.');
        }
        if (isset($input['my_template_id']) && ! $this->session()->can('templates:read')) {
            throw new ToolProblem('This key may not use the person\'s own templates.');
        }
        $limiter = 'mcp-new-sites:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($limiter, self::PER_DAY)) {
            throw new ToolProblem('Up to '.self::PER_DAY.' sites a day can be started this way. The person can start more on the "New site" page.');
        }
        $site = $this->sites->createTenant($user, ['store_name' => trim($input['name']), 'domain' => $input['address']]
            + (isset($input['my_template_id']) ? ['user_template_id' => $input['my_template_id']] : ['template_key' => $input['template']]), $input['kind']);
        RateLimiter::hit($limiter, 86400);

        return ['site' => ['id' => $site->id, 'name' => $site->store_name, 'kind' => $site->site_type, 'status' => $site->status, 'address' => $site->publicUrl('/')],
            'note' => 'The site is being set up. Call get_site in half a minute, until its status is "active".'];
    }
}
