<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class ImageWithText extends SectionType
{
    public function key(): string { return 'image-with-text'; }

    public function name(): string { return 'Picture with text'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'A picture beside a heading, a few paragraphs and a button.'; }

    public function fields(): array
    {
        return [
            Field::image('image', 'Picture'),
            Field::text('heading', 'Heading', 120),
            Field::richtext('body', 'Text', 4000),
            Field::text('button_label', 'Button label (optional)', 40),
            Field::link('button_link', 'Button link'),
            Field::select('image_side', 'Picture', ['left' => 'On the left', 'right' => 'On the right']),
            Field::select('ratio', 'Picture shape', ['auto' => 'Template style', 'square' => 'Square', 'portrait' => 'Portrait', 'landscape' => 'Landscape']),
            Field::select('fit', 'Picture fit', ['cover' => 'Fill the area', 'contain' => 'Show the whole picture']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'A closer look',
            'body' => '<p>Use a picture and a few sentences to show one thing you are proud of: how something is made, the place you work in, or the people who do it.</p>',
        ];
    }
}
