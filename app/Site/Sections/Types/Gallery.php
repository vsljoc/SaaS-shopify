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

    public function description(): string { return 'Up to twelve pictures with short captions.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('layout', 'Layout', ['grid' => 'Even grid', 'mosaic' => 'First picture larger', 'carousel' => 'Carousel, one at a time in the middle']),
            Field::range('columns', 'Pictures per row on a computer', 2, 4, 3),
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
                'max' => 12,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('caption', 'Caption (optional)', 140),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Gallery'];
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
