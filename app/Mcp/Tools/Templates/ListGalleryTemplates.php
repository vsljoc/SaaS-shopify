<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\UserTemplateService;
use App\Site\TemplateRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListGalleryTemplates extends AccountTool
{
    private const PER_PAGE = 40;

    protected const SCOPES = ['templates:read', 'sites:write'];

    protected string $name = 'list_gallery_templates';

    protected string $title = 'Template gallery';

    protected string $description = 'The templates everyone can use, for a new site or to copy and change.';

    public function __construct(private readonly TemplateRegistry $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['ecommerce', 'dynamic_website'])->description('Online stores or websites.')->required(),
            'search' => $schema->string()->description('Words to look for in the name and description.'),
            'page' => $schema->integer()->description('1 for the first '.self::PER_PAGE.'.'),
        ];
    }

    protected function rules(): array
    {
        return ['kind' => ['required', Rule::in(['ecommerce', 'dynamic_website'])], 'search' => ['sometimes', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000']];
    }

    protected function run(array $input): array
    {
        $words = preg_split('/\s+/u', mb_strtolower($input['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $found = array_values(array_filter($this->templates->allFor($input['kind']), static function (array $t) use ($words): bool {
            $text = mb_strtolower($t['name'].' '.$t['description'].' '.$t['key'].' '.$t['style']);

            return $t['status'] === 'published' && array_filter($words, static fn (string $word): bool => ! str_contains($text, $word)) === [];
        }));
        $page = (int) ($input['page'] ?? 1);

        return [
            'templates' => array_map(static fn (array $t): array => [
                'key' => $t['key'], 'name' => $t['name'], 'description' => $t['description'],
                'colours' => array_intersect_key($t['theme'], ['canvas' => 1, 'ink' => 1, 'accent' => 1, 'surface' => 1]),
                'can_be_copied' => ! UserTemplateService::isHotel($t['key']), 'preview' => route('templates.preview', ['key' => $t['key']]),
            ], array_slice($found, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
            'total' => count($found),
        ];
    }
}
