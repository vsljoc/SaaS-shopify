<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Catalogue\TopCategories;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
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
            Field::select('layout', 'Layout', ['classic' => 'Logo left, menu right', 'centered' => 'Logo and menu centred', 'split' => 'Logo in the middle, menu on both sides', 'storebar' => 'Store bar: search box in the middle, menu on a coloured bar below']),
            Field::toggle('sticky', 'Keep the header at the top while scrolling', true),
            Field::toggle('hide_on_scroll', 'Hide while scrolling down, show again when scrolling up', false)->help('Needs the header to stay at the top while scrolling.'),
            Field::toggle('floating', 'A floating rounded bar instead of a full-width strip', false),
            Field::toggle('transparent', 'See-through over a full-width first picture', false)->help('When a page starts with a full-width picture or slideshow, the header sits on it in white and turns solid once visitors scroll.'),
            Field::toggle('show_menu', 'Show the menu', true),
            Field::text('location_label', 'Location beside the logo (optional)', 40)->help('e.g. Karachi or Delivering to Bandra. Shows a pin and the place.'),
            Field::link('location_link', 'Location opens (optional)'),
            Field::text('cta_label', 'Button label (optional)', 40),
            Field::link('cta_link', 'Button link'),
            Field::link('search_link', 'Search icon opens (online stores)')->help('Choose the page with your product list and its search box. Leave it empty to hide the search icon.'),
            Field::text('search_hint', 'Search box hint (store bar)', 60),
            Field::toggle('category_menu', 'All categories button on the bar (store bar)', true)->help('Lists your top-level categories.'),
            Field::text('support_label', 'Line beside the phone (store bar)', 40),
            Field::text('support_phone', 'Phone on the bar (store bar, optional)', 30),
            Field::color('bar_color', 'Bar colour (store bar)'),
        ];
    }

    public function defaults(): array
    {
        return ['brand' => 'Your site'];
    }

    /** The store bar's "All categories" list. */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $bar = ($settings['layout'] ?? '') === 'storebar' && ($settings['category_menu'] ?? true);

        return ['categories' => $bar ? TopCategories::links($context, 16, images: true) : []];
    }
}
