<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Header extends SectionType
{
    public function key(): string { return 'header'; }

    public function name(): string { return 'Header'; }

    public function group(): string { return 'layout'; }

    public function isGlobal(): bool { return true; }

    public function fields(): array
    {
        return [
            Field::image('logo', 'Logo')->help('JPG, PNG or WebP. Without a logo your site name shows as text.'),
            Field::range('logo_height', 'Logo height (px)', 24, 72, 40, 4),
            Field::text('brand', 'Site name', 80)->required(),
            Field::select('layout', 'Layout', ['classic' => 'Logo left, menu right', 'centered' => 'Logo and menu centred']),
            Field::toggle('sticky', 'Keep the header at the top while scrolling', true),
            Field::toggle('show_menu', 'Show the menu', true),
            Field::text('cta_label', 'Button label (optional)', 40),
            Field::link('cta_link', 'Button link'),
            Field::link('search_link', 'Search icon opens (online stores)')->help('Choose the page with your product list and its search box. Leave it empty to hide the search icon.'),
        ];
    }

    public function defaults(): array
    {
        return ['brand' => 'Your site'];
    }
}
