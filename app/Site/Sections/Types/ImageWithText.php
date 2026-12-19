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
            Field::text('signature', 'Handwritten words after the heading (optional)', 40)->help('Like a name: "Hi, I\'m" then "Lindsay" in handwriting.'),
            Field::select('signature_font', 'Handwriting', ['great-vibes' => 'Great Vibes', 'dancing-script' => 'Dancing Script'], 'great-vibes'),
            Field::text('tagline', 'Small spaced line under the heading (optional)', 120),
            Field::text('initial', 'Large letter beside the text (optional)', 2)->help('One or two letters set very large, like the first letter of the heading.'),
            Field::richtext('body', 'Text', 4000),
            Field::text('button_label', 'Button label (optional)', 40),
            Field::link('button_link', 'Button link'),
            Field::text('about', 'Fill in on the form (optional)', 160)->help('When the button opens a page with a form, the form starts with this: one of its choices, or any words, like a room or a class.'),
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
