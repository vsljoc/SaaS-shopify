<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Team extends SectionType
{
    public function key(): string { return 'team'; }

    public function name(): string { return 'Team'; }

    public function group(): string { return 'people'; }

    public function description(): string { return 'The people behind the work, with a photo, role and a short note.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'member' => [
                'name' => 'Person',
                'max' => 12,
                'fields' => [
                    Field::image('photo', 'Photo'),
                    Field::text('name', 'Name', 80)->required(),
                    Field::text('role', 'Role', 80),
                    Field::textarea('bio', 'Short note', 400),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'The people behind the work'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'member', 'settings' => ['photo' => null, 'name' => 'First person', 'role' => 'Their role', 'bio' => 'A line about what they do and how long they have done it.']],
            ['type' => 'member', 'settings' => ['photo' => null, 'name' => 'Second person', 'role' => 'Their role', 'bio' => 'A line about what they do and how long they have done it.']],
            ['type' => 'member', 'settings' => ['photo' => null, 'name' => 'Third person', 'role' => 'Their role', 'bio' => 'A line about what they do and how long they have done it.']],
        ];
    }
}
