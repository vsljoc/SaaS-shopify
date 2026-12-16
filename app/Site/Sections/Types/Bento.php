<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

/**
 * Bento grid: tiles of different sizes side by side, each one of a few kinds: words, a figure that
 * counts up ([data-sf-count], storefront.js), a price range ("Starts from … / Up to …"), a picture
 * with words over it, or a block in the accent colour. Tiles can link somewhere with a button.
 */
final class Bento extends SectionType
{
    public const KINDS = ['text' => 'Words', 'number' => 'A figure (counts up)', 'price' => 'Price range', 'picture' => 'Picture with words over it', 'accent' => 'Accent colour block'];
    public const SIZES = ['small' => 'Small', 'wide' => 'Wide (two across)', 'tall' => 'Tall (two down)', 'large' => 'Large (two across, two down)'];

    public function key(): string { return 'bento'; }

    public function name(): string { return 'Bento grid'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Tiles of different sizes: words, a figure that counts up, a price range, pictures and an accent block.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small line above the heading', 80),
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::range('columns', 'Tiles per row on a computer', 2, 4, 3),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'tile' => [
                'name' => 'Tile',
                'max' => 9,
                'fields' => [
                    Field::select('kind', 'Kind', self::KINDS, 'text'),
                    Field::select('size', 'Size', self::SIZES, 'small'),
                    Field::image('image', 'Picture or icon (optional)'),
                    Field::text('figure', 'Figure (a figure tile), e.g. 1k+ or 98%', 20),
                    Field::text('title', 'Title', 120),
                    Field::textarea('text', 'Text', 300),
                    Field::text('price_from', 'Starts from (price range), e.g. ₹9,999', 30),
                    Field::text('price_to', 'Up to (price range), e.g. ₹1,00,000', 30),
                    Field::text('button_label', 'Button label (optional)', 30),
                    Field::link('link', 'Button link'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Why clients choose us', 'columns' => 3];
    }

    public function defaultBlocks(): array
    {
        $tile = fn (string $kind, string $size, array $s) => ['type' => 'tile', 'settings' => $s + ['kind' => $kind, 'size' => $size, 'image' => null, 'figure' => '', 'title' => '', 'text' => '', 'price_from' => '', 'price_to' => '', 'button_label' => '', 'link' => null]];

        return [
            $tile('price', 'tall', ['title' => 'Choose a package that fits your plans', 'price_from' => '₹9,999', 'price_to' => '₹1,00,000']),
            $tile('text', 'wide', ['title' => 'Your story, our lens', 'text' => 'Photography, films and drone coverage from one team.']),
            $tile('number', 'small', ['figure' => '1k+', 'title' => 'Reviews', 'text' => 'Every frame tells a story worth remembering.']),
            $tile('accent', 'small', ['title' => 'Where ideas meet craft']),
        ];
    }

    public function validate(array $settings): array
    {
        return [];
    }
}
