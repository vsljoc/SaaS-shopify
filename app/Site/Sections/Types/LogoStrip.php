<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class LogoStrip extends SectionType
{
    public function key(): string { return 'logo-strip'; }

    public function name(): string { return 'Logos'; }

    public function group(): string { return 'people'; }

    public function description(): string { return 'A row of client, partner or press logos. Without a logo the name is set as text.'; }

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
            'logo' => [
                'name' => 'Logo',
                'max' => 12,
                'fields' => [
                    Field::image('image', 'Logo'),
                    Field::text('name', 'Name', 80)->required(),
                    Field::link('link', 'Link (optional)'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Clients and partners'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'logo', 'settings' => ['image' => null, 'name' => 'First client', 'link' => ['kind' => 'none', 'page' => null, 'url' => null]]],
            ['type' => 'logo', 'settings' => ['image' => null, 'name' => 'Second client', 'link' => ['kind' => 'none', 'page' => null, 'url' => null]]],
            ['type' => 'logo', 'settings' => ['image' => null, 'name' => 'Third client', 'link' => ['kind' => 'none', 'page' => null, 'url' => null]]],
            ['type' => 'logo', 'settings' => ['image' => null, 'name' => 'Fourth client', 'link' => ['kind' => 'none', 'page' => null, 'url' => null]]],
        ];
    }
}
