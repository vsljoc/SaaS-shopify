<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Footer extends SectionType
{
    public function key(): string { return 'footer'; }

    public function name(): string { return 'Footer'; }

    public function group(): string { return 'layout'; }

    public function isGlobal(): bool { return true; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Name in the footer', 80),
            Field::textarea('text', 'Footer text', 280)->help('Address, opening hours or a short line about you.'),
            Field::text('email', 'Contact email (optional)', 254),
            Field::text('phone', 'Phone (optional)', 40),
            Field::toggle('show_menu', 'Show the footer menu', true),
            Field::text('fine_print', 'Small print', 160)->help('Leave empty to show © with the year and your site name.'),
        ];
    }

    public function blocks(): array
    {
        return [
            'social' => [
                'name' => 'Social link',
                'max' => 8,
                'fields' => [
                    Field::select('network', 'Network', ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'behance' => 'Behance', 'dribbble' => 'Dribbble']),
                    Field::link('link', 'Profile address'),
                ],
            ],
        ];
    }
}
