<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class ImageBanner extends SectionType
{
    public function key(): string { return 'image-banner'; }

    public function name(): string { return 'Picture banner'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'A wide picture with a heading and a button set on it.'; }

    public function fields(): array
    {
        return [
            Field::image('image', 'Picture'),
            Field::text('heading', 'Heading', 100),
            Field::textarea('text', 'Text', 300),
            Field::text('button_label', 'Button label (optional)', 40),
            Field::link('button_link', 'Button link'),
            Field::range('overlay', 'Darken the picture (%)', 20, 80, 45, 5)->help('Keeps the words readable on a bright picture.'),
            Field::select('height', 'Height', ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'], 'medium'),
            Field::select('align', 'Text position', ['left' => 'Left', 'center' => 'Centre']),
            Field::range('focus_x', 'Focal point across (%)', 0, 100, 50),
            Field::range('focus_y', 'Focal point down (%)', 0, 100, 50),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'One line worth a big picture', 'text' => 'A sentence that tells visitors what to do next.'];
    }
}
