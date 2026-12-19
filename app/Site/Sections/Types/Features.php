<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Features extends SectionType
{
    public function key(): string { return 'features'; }

    public function name(): string { return 'Features'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Short titled points: services, reasons to choose you or the steps of your process.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('layout', 'Layout', ['columns' => 'Side by side', 'rows' => 'One per row', 'spotlight' => 'First one large, the rest as a list beside it', 'overlap' => 'Pictures with the words on a card over their lower edge', 'overlay' => 'Title and a short line over the picture, the rest under it', 'boxes' => 'Boxes: an icon, the title on a coloured bar, a checklist', 'slider' => 'Those cards in one row, with arrows', 'carousel' => 'Carousel: one card in the middle, the others dimmed beside it', 'cards' => 'White cards in one row with arrows (deals, places)']),
            Field::toggle('picture_below', 'Cards: picture under the words', false),
            Field::select('overlay_position', 'Words over the picture (title over the picture)', ['center' => 'In the middle', 'top' => 'Top left'], 'center'),
            Field::range('columns', 'Items per row on a computer', 2, 4, 3),
            Field::select('ratio', 'Picture shape', ['auto' => 'Template style', 'portrait' => 'Portrait', 'tall' => 'Tall portrait', 'square' => 'Square', 'landscape' => 'Landscape', 'wide' => 'Wide (16:9)']),
            Field::text('link_label', 'Link beside the heading (optional)', 40)->help('A small "View all" style link at the right of the heading.'),
            Field::link('link', 'That link opens'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'feature' => [
                'name' => 'Item',
                'max' => 8,
                'fields' => [
                    Field::text('title', 'Title', 80)->required(),
                    Field::text('subtitle', 'Short line under the title (optional)', 80)->help('Like a place or a tagline: Lakeside Farm, Nashik.'),
                    Field::textarea('text', 'Text', 400),
                    Field::textarea('points', 'Checklist (optional, one point per line)', 600),
                    Field::image('image', 'Picture (optional)'),
                    Field::link('link', 'Link (optional)')->help('Makes the whole item a link, with an arrow after the title.'),
                    Field::text('button_label', 'Button label (optional)', 30)->help('With a link: shows a button such as "Book now" instead of the arrow.'),
                    Field::text('about', 'Fill in on the form (optional)', 160)->help('When the button opens a page with a form, the form starts with this: one of its choices, or any words, like a room or a class.'),
                    Field::text('price', 'Price line (optional)', 40)->help('Shown bold at the foot of the item, e.g. "from ₹5,338".'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'What we offer'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'feature', 'settings' => ['title' => 'Made to order', 'text' => 'Say what is special about how you work, in a sentence or two.', 'image' => null]],
            ['type' => 'feature', 'settings' => ['title' => 'Delivered with care', 'text' => 'Tell visitors what happens after they choose you.', 'image' => null]],
            ['type' => 'feature', 'settings' => ['title' => 'Here to help', 'text' => 'Explain how to reach you and how quickly you reply.', 'image' => null]],
        ];
    }
}
