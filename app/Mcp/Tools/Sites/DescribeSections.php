<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\ToolSwitches;
use App\Site\Fonts;
use App\Site\Sections\Registry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class DescribeSections extends AccountTool
{
    protected const SCOPES = ['sites:read', 'templates:read'];

    protected string $name = 'describe_sections';

    protected string $title = 'Section types';

    protected string $description = 'What pages can be built from. Without "types": every section type with one line about it, and how links, pictures, fonts and styles are written. With "types": all settings of those types and an example.';

    public function __construct(private readonly Registry $registry, private readonly ToolSwitches $switches) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['ecommerce', 'dynamic_website'])->description('Kind of the site or template.')->required(),
            'types' => $schema->array()->items($schema->string())->max(12)->description('Up to 12 types, for example ["hero", "faq", "header"].'),
        ];
    }

    protected function rules(): array
    {
        return ['kind' => ['required', Rule::in(['ecommerce', 'dynamic_website'])], 'types' => ['sometimes', 'array', 'list', 'max:12'], 'types.*' => ['string', 'max:60']];
    }

    protected function run(array $input): array
    {
        // A Booking section cannot be added while booking is switched off, as in the editor.
        $all = array_filter($this->registry->definitions($input['kind']), fn (array $d): bool => $d['key'] !== 'booking' || ($this->switches->on('calendar') && $this->switches->on('connections')));
        if (($input['types'] ?? []) !== []) {
            $wanted = array_values(array_filter($all, static fn (array $d): bool => in_array($d['key'], $input['types'], true)));

            return ['types' => array_map(fn (array $d): array => $d + ['example' => array_diff_key($this->registry->make($d['key']), ['id' => 1])], $wanted),
                'unknown' => array_values(array_diff($input['types'], array_column($wanted, 'key')))];
        }
        $line = static fn (array $d): array => ['type' => $d['key'], 'name' => $d['name'], 'group' => $d['group'], 'about' => $d['description']];

        return [
            'sections' => array_values(array_map($line, array_filter($all, static fn (array $d): bool => ! $d['global']))),
            'on_every_page' => array_values(array_map($line, array_filter($all, static fn (array $d): bool => $d['global']))),
            'link' => '{"kind": "page", "page": <id>} to a page of the site (in a template: the page\'s address, "" for home), {"kind": "url", "url": "https://… or /shop or mailto: or tel:"}, in stores {"kind": "category"|"collection"|"product", "id": <id>}, or {"kind": "none"}.',
            'picture' => 'On a site the number of a picture from list_pictures or add_picture. In a template "asset:<name>" as get_template lists them. null for none.',
            'section_style' => [
                'background' => '{"type": "color", "color": "#rrggbb"} or {"type": "gradient", "gradient": {"from", "to", "angle": 0-360, "kind": "linear"|"radial"}} or {"type": "image", "image": <picture>, "size": "cover"|"contain", "position": "center"|"top"|"bottom"|"left"|"right", "overlay": {"color", "opacity": 0-90}}',
                'text' => '{"color", "heading", "accent": "#rrggbb", "align": "left"|"center"|"right"}',
                'type' => '{"heading_font", "body_font": <font key>, "heading_size": 16-120, "body_size": 12-24, "heading_weight": 300-900, "heading_case": "upper"|"none", "heading_spacing": -5-20, "line_height": 110-200}',
                'spacing' => '{"top", "bottom": 0-240, "width": "narrow"|"wide"|"full", "radius": 0-32}',
                'visibility' => '{"phone", "tablet", "desktop": true|false}',
            ],
            'site_style' => [
                'palette' => '{"canvas", "ink", "accent", "surface"}: all four as "#rrggbb" (page, text, accent, cards)',
                'fonts' => '"heading_font" and "body_font": a font key',
                'sizes' => '"base_size": 14-20, "radius": 0-24',
                'shapes' => '"button": "pill"|"square", "card_shape": "rounded"|"arch", "heading_line": "before"|"split"|"sides", "motion": "fade-up"|"fade"|"zoom", "card_badge": "sale"|"off"|"hot", "quick_add": true, "featured_label": up to 20 characters',
            ],
            'fonts' => array_map(static fn (array $f): string => $f['key'].' ('.$f['category_name'].')', Fonts::forEditor()),
        ];
    }
}
