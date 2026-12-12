<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Hero extends SectionType
{
    public function key(): string { return 'hero'; }

    public function name(): string { return 'Hero'; }

    public function group(): string { return 'intro'; }

    public function description(): string { return 'A large heading with a picture and up to two buttons.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 140)->required()->help('Keep it to one short sentence so it stays on two lines.'),
            Field::textarea('text', 'Text under the heading', 360),
            Field::image('image', 'Picture'),
            Field::select('layout', 'Layout', [
                'auto' => 'Template style',
                'split' => 'Text beside the picture',
                'stacked' => 'Picture below the text',
                'overlay' => 'Text on the picture',
                'text' => 'Text only',
            ]),
            Field::text('button_label', 'Button label', 40),
            Field::link('button_link', 'Button link'),
            Field::text('button2_label', 'Second button label', 40),
            Field::link('button2_link', 'Second button link'),
            Field::range('height', 'Picture height (px)', 280, 700, 440, 10),
            Field::toggle('full_screen', 'Fill the screen, edge to edge', false)->help('For the "Text on the picture" layout: the picture fills the whole first screen.'),
            Field::toggle('float', 'Let the picture float gently', false)->help('For pictures cut out on a plain background, such as a phone or a product. Shows in Preview and on the live site, not while editing.'),
            Field::toggle('zoom', 'Slowly zoom the picture', false)->help('A gentle, continuous zoom. Shows in Preview and on the live site, not while editing.'),
            Field::select('fit', 'Picture fit', ['cover' => 'Fill the area', 'contain' => 'Show the whole picture']),
            Field::range('focus_x', 'Focal point across (%)', 0, 100, 50),
            Field::range('focus_y', 'Focal point down (%)', 0, 100, 50),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Say what you do in one line', 'text' => 'One or two sentences that tell visitors why they are here.', 'button_label' => 'See more'];
    }
}
