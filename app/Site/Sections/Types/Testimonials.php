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

    public function description(): string { return 'Quotes from customers or clients, with their name.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'quote' => [
                'name' => 'Quote',
                'max' => 8,
                'fields' => [
                    Field::textarea('quote', 'Quote', 500)->required(),
                    Field::text('name', 'Name', 80),
                    Field::text('role', 'Role or place (optional)', 120),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'What people say'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'quote', 'settings' => ['quote' => 'Paste a few words a happy customer wrote to you, with their permission.', 'name' => 'Customer’s name', 'role' => 'Their city']],
            ['type' => 'quote', 'settings' => ['quote' => 'Short, specific quotes read best: what they bought or asked for, and what they liked.', 'name' => 'Customer’s name', 'role' => 'Their city']],
        ];
    }
}
