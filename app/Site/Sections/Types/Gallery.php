<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Gallery extends SectionType
{
    public function key(): string { return 'gallery'; }

    public function name(): string { return 'Gallery'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'Up to thirty pictures with captions: a grid, rows that fill the width, a strip or a carousel, opening full screen.'; }

    public const MAX = 30;

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('layout', 'Layout', [
                'grid' => 'Even grid', 'mosaic' => 'First picture larger',
                'justified' => 'Rows that fill the width (pictures keep their shape)',
                'strip' => 'Strip: several side by side, scrolled with arrows',
                'carousel' => 'Carousel, one at a time in the middle',
            ]),
            Field::range('columns', 'Pictures per row on a computer (grid, strip)', 2, 6, 3),
            Field::range('row_height', 'Row height (rows that fill the width)', 160, 420, 260, 20),
            Field::toggle('full_width', 'Edge to edge, without side margins', false),
            Field::toggle('lightbox', 'Open pictures full screen when clicked', true),
            Field::toggle('filters', 'Buttons to show one category at a time', false)->help('Give pictures a category below; a button appears for each one.'),
            Field::text('all_label', 'Label of the "everything" button', 30),
            Field::select('ratio', 'Picture shape', ['auto' => 'Template style', 'square' => 'Square', 'portrait' => 'Portrait', 'landscape' => 'Landscape']),
            Field::text('link_label', 'Link beside the heading (optional)', 40)->help('A small "View all" style link at the right of the heading.'),
            Field::link('link', 'That link opens'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'image' => [
                'name' => 'Picture',
                'max' => self::MAX,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('caption', 'Caption (optional)', 140),
                    Field::text('category', 'Category (optional)', 40)->help('For the category buttons, e.g. Weddings or Portraits.'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Gallery', 'all_label' => 'All'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'image', 'settings' => ['image' => null, 'caption' => '']],
            ['type' => 'image', 'settings' => ['image' => null, 'caption' => '']],
            ['type' => 'image', 'settings' => ['image' => null, 'caption' => '']],
        ];
    }
}
