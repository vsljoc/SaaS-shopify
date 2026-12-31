<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use Closure;
use App\Site\PageSlugs;
use App\Site\TemplateRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;

/** Arguments that the site tools and the template tools share, so both are edited in the same way. */
trait EditsContent
{
    /** Title, address and text for search engines. @return array<string, mixed> */
    protected function pageRules(bool $new): array
    {
        return [
            'title' => [$new ? 'required' : 'sometimes', 'string', 'min:1', 'max:120'],
            'slug' => ['sometimes', 'string', 'max:80', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! PageSlugs::isValid($value) || PageSlugs::isReserved($value)) {
                    $fail('Use lowercase letters, numbers and hyphens, and not a word the site needs itself.');
                }
            }],
            'seo_title' => ['sometimes', 'string', 'max:70'],
            'seo_description' => ['sometimes', 'string', 'max:160'],
        ];
    }

    protected function pageSchema(JsonSchema $schema, bool $new): array
    {
        $title = $schema->string()->description('Page title, up to 120 characters.');

        return [
            'title' => $new ? $title->required() : $title,
            'slug' => $schema->string()->description('Address of the page: "our-story" for /our-story. Left out: made from the title for a new page, unchanged for another. The home page has none.'),
            'seo_title' => $schema->string()->description('Title in search results, up to 70 characters.'),
            'seo_description' => $schema->string()->description('Text in search results, up to 160 characters.'),
        ];
    }

    protected function sectionRules(): array
    {
        return [
            'changes' => ['sometimes', 'array', 'list', 'max:60'],
            'changes.*' => ['array:action,id,type,after,settings,blocks,hidden,style'],
            'changes.*.action' => ['required', Rule::in(['add', 'change', 'move', 'remove'])],
            'changes.*.id' => ['nullable', 'string', 'max:40'],
            'changes.*.type' => ['nullable', 'string', 'max:60'],
            'changes.*.after' => ['nullable', 'string', 'max:40'],
        ] + $this->partRules('changes.*.');
    }

    protected function sectionSchema(JsonSchema $schema): array
    {
        return ['changes' => $schema->array()->max(60)->description('Changes to the sections, done in this order. Everything you do not name stays as it is.')->items($schema->object([
            'action' => $schema->string()->enum(['add', 'change', 'move', 'remove'])->required(),
            'id' => $schema->string()->description('Section to change, move or remove, from get_page or get_template.'),
            'type' => $schema->string()->description('For "add": a section type from describe_sections.'),
            'after' => $schema->string()->description('For "add" and "move": id of the section it goes after, or "start". Left out: at the end.'),
        ] + $this->partSchema($schema)))];
    }

    /** Accent, style, menus, header, footer, announcement and site-wide text for search engines. */
    protected function designRules(): array
    {
        $rules = [
            'accent' => ['sometimes', Rule::in(['template', ...array_keys(TemplateRegistry::ACCENTS)])],
            'style' => ['sometimes', 'array'],
            'menus' => ['sometimes', 'array:header,footer'],
            'menus.header' => ['sometimes', 'array', 'list', 'max:40'],
            'menus.footer' => ['sometimes', 'array', 'list', 'max:40'],
            'seo' => ['sometimes', 'array:title,description'],
            'seo.title' => ['sometimes', 'string', 'max:70'],
            'seo.description' => ['sometimes', 'string', 'max:160'],
        ];
        foreach (['header', 'footer', 'announcement'] as $part) {
            $rules += [$part => ['sometimes', 'array:settings,blocks,hidden,style']] + $this->partRules($part.'.');
        }

        return $rules;
    }

    protected function designSchema(JsonSchema $schema): array
    {
        $part = fn (string $what) => $schema->object($this->partSchema($schema))->description($what.' Settings: describe_sections with this type.');

        return [
            'accent' => $schema->string()->enum(['template', ...array_keys(TemplateRegistry::ACCENTS)])->description('Accent colour. "template" is the look\'s own; a palette in "style" wins over it.'),
            'style' => $schema->object()->description('Colours, fonts and shapes for the whole site; see "site_style" in describe_sections. Only the keys you send change; null puts one back to the look\'s own.'),
            'menus' => $schema->object([
                'header' => $schema->array()->items($schema->object())->description('The whole header menu: [{"label", "link", "children": [{"label", "link"}]}], links as in describe_sections.'),
                'footer' => $schema->array()->items($schema->object())->description('The whole footer menu, without children.'),
            ])->description('A menu you send replaces that menu.'),
            'seo' => $schema->object(['title' => $schema->string(), 'description' => $schema->string()])->description('Title and text of the site in search results.'),
            'header' => $part('The top bar: name, logo and buttons.'),
            'footer' => $part('The bottom of every page.'),
            'announcement' => $part('The strip above the header. It shows while its setting "enabled" is true.'),
        ];
    }

    /** What ContentEdits::design() takes. */
    protected function designInput(array $input): array
    {
        if (isset($input['accent'])) {
            $input['accent_token'] = $input['accent'];
        }

        return array_diff_key($input, ['accent' => 1, 'site_id' => 1, 'my_template_id' => 1]);
    }

    /** The design as the tools show it. */
    protected function designView(array $theme): array
    {
        return array_filter([
            'look' => $theme['template_key'] ?? null,
            'accent' => $theme['accent_token'] ?? 'template',
            'style' => $theme['style'] ?? [],
            'menus' => $theme['menus'] ?? [],
            'seo' => $theme['seo'] ?? [],
            'header' => $theme['sections']['header'] ?? null,
            'footer' => $theme['sections']['footer'] ?? null,
            'announcement' => $theme['sections']['announcement'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function partRules(string $at): array
    {
        return [
            $at.'settings' => ['nullable', 'array'],
            $at.'blocks' => ['nullable', 'array', 'list', 'max:100'],
            $at.'hidden' => ['nullable', 'boolean'],
            $at.'style' => ['nullable', 'array'],
        ];
    }

    private function partSchema(JsonSchema $schema): array
    {
        return [
            'settings' => $schema->object()->description('Settings to change, by key. Those you leave out keep their value.'),
            'blocks' => $schema->array()->items($schema->object())->description('The whole list of items: [{"type", "settings"}]. Send an item\'s "id" to keep it; {"id": "…"} alone keeps it as it is.'),
            'hidden' => $schema->boolean()->description('Hide it without removing it.'),
            'style' => $schema->object()->description('Background, text, type and spacing of this section only; see "section_style" in describe_sections.'),
        ];
    }
}
