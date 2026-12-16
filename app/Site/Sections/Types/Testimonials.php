<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Testimonials extends SectionType
{
    public function key(): string { return 'testimonials'; }

    public function name(): string { return 'Testimonials'; }

    public function group(): string { return 'people'; }

    public function description(): string { return 'Quotes from customers or clients: cards, one large quote at a time over a picture, a rating band, or a strip that keeps moving.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small line above the heading', 80),
            Field::text('heading', 'Heading', 120),
            Field::select('layout', 'Layout', [
                'cards' => 'Cards side by side',
                'slider' => 'One large quote at a time, over a picture',
                'rating' => 'Rating band: your score beside one large quote',
                'marquee' => 'A strip of cards that keeps moving',
            ], 'cards'),
            Field::image('image', 'Picture behind the quotes (one at a time)'),
            Field::range('overlay', 'Darken the picture (%)', 0, 85, 55, 5),
            Field::range('autoplay', 'Next quote after (seconds, 0 = only by hand)', 0, 12, 7),
            Field::text('score', 'Rating (rating band), e.g. 5.0', 8),
            Field::text('score_text', 'Line under the rating, e.g. on Google and WedMeGood', 80),
            Field::link('score_link', 'The rating line opens (optional)'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'quote' => [
                'name' => 'Quote',
                'max' => 12,
                'fields' => [
                    Field::textarea('quote', 'Quote', 500)->required(),
                    Field::text('name', 'Name', 80),
                    Field::text('role', 'Role or place (optional)', 120),
                    Field::range('stars', 'Stars (0 = none)', 0, 5, 0),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'What people say', 'layout' => 'cards'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'quote', 'settings' => ['quote' => 'Paste a few words a happy customer wrote to you, with their permission.', 'name' => 'Customer’s name', 'role' => 'Their city']],
            ['type' => 'quote', 'settings' => ['quote' => 'Short, specific quotes read best: what they bought or asked for, and what they liked.', 'name' => 'Customer’s name', 'role' => 'Their city']],
        ];
    }
}
