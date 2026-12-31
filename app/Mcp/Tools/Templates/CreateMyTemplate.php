<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;

final class CreateMyTemplate extends AccountTool
{
    protected const SCOPES = ['templates:write'];

    protected string $name = 'create_my_template';

    protected string $title = 'Make a template';

    protected string $description = 'Makes a template of the person\'s own: a copy of a gallery template, of one of their sites or of another template of theirs, or an empty one in the look of a gallery template. Change it afterwards with the other my_template tools. Only they can see it.';

    public function __construct(private readonly UserTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Up to 60 characters.')->required(),
            'description' => $schema->string()->description('Up to 200 characters.'),
            'from' => $schema->string()->enum(['gallery', 'site', 'my_template', 'empty'])->description('What to start from.')->required(),
            'source' => $schema->string()->description('For "gallery" and "empty" the key of a gallery template, for "site" a site id, for "my_template" its id.')->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'], 'description' => ['sometimes', 'string', 'max:200'],
            'from' => ['required', Rule::in(['gallery', 'site', 'my_template', 'empty'])], 'source' => ['required', 'string', 'max:60'],
        ];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $details = [trim($input['name']), trim($input['description'] ?? '')];
        if ($input['from'] === 'site' && ! $this->session()->can('sites:read')) {
            throw new ToolProblem('This key may not look at sites, so it cannot copy one.');
        }
        $made = match ($input['from']) {
            'gallery' => $this->templates->copyGallery($user, $input['source'], ...$details),
            'site' => $this->templates->copySite($user, $this->session()->site($input['source']), ...$details),
            'my_template' => $this->templates->copyOwn($user, $input['source'], ...$details),
            'empty' => $this->templates->start($user, $input['source'], ...$details),
        };

        return ['my_template_id' => $made->id, 'name' => $made->name, 'kind' => $made->kind, 'look' => $made->look,
            'pages' => array_map(static fn (array $p): string => $p['slug'] ?: 'home', $made->preset['pages']),
            'preview' => route('mcp.templates.preview', ['id' => $made->id])];
    }
}
