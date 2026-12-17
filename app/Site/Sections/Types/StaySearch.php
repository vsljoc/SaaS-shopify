<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Stays\StaySearch as Search;

/**
 * A search panel for stays: a heading, up to four icon tabs (e.g. Stays, Flights, Cabs), a search bar
 * (where, check-in and check-out, guests and rooms) and up to five pictures in a collage that pop in
 * one by one. The bar sends a GET request with the StaySearch fields to the chosen page, where a
 * "Stay enquiry" section (or, later, a booking backend) reads them. Suggestions typed one after another
 * into the empty search box come from the hints list (storefront.js, not in the editor or with
 * reduced motion).
 */
final class StaySearch extends SectionType
{
    public const ICONS = ['bed' => 'Bed (stays)', 'plane' => 'Plane', 'car' => 'Car', 'beach' => 'Beach', 'train' => 'Train', 'bus' => 'Bus', 'spa' => 'Spa', 'food' => 'Food'];

    public function key(): string { return 'stay-search'; }

    public function name(): string { return 'Stay search'; }

    public function group(): string { return 'intro'; }

    public function description(): string { return 'A heading, a search bar for stays with dates and guests, and a picture collage.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120)->required(),
            Field::toggle('dot', 'Accent dot after the heading', true),
            Field::textarea('text', 'Text under the heading (optional)', 300),
            Field::text('placeholder', 'Words in the empty search box', 60),
            Field::textarea('hints', 'Suggestions typed into the empty box, one per line (optional)', 600)->help('For example "Hotels in Goa with a pool". Up to 6 lines.'),
            Field::toggle('show_dates', 'Ask for check-in and check-out', true),
            Field::toggle('show_guests', 'Ask for guests and rooms', true),
            Field::text('button_label', 'Button label', 30),
            Field::link('search_link', 'Search opens')->help('A page with a "Stay enquiry" section; the search is passed on to it.'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'tab' => [
                'name' => 'Icon tab',
                'max' => 4,
                'fields' => [
                    Field::select('icon', 'Icon', self::ICONS),
                    Field::text('label', 'Label', 30)->required(),
                    Field::link('link', 'Link (optional)'),
                    Field::toggle('active', 'Highlighted (the one this page is about)', false),
                ],
            ],
            'picture' => [
                'name' => 'Collage picture',
                'max' => 5,
                'fields' => [
                    Field::image('image', 'Picture'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Find a stay you will love', 'placeholder' => 'Search places or hotels', 'button_label' => 'Search', 'background' => 'surface'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'tab', 'settings' => ['icon' => 'bed', 'label' => 'Stays', 'link' => null, 'active' => true]],
            ['type' => 'picture', 'settings' => ['image' => null]],
            ['type' => 'picture', 'settings' => ['image' => null]],
            ['type' => 'picture', 'settings' => ['image' => null]],
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $hints = array_values(array_filter(array_map(
            fn ($line) => mb_substr(trim($line), 0, 80),
            preg_split('/\R/', (string) ($settings['hints'] ?? '')) ?: []
        ), fn ($line) => $line !== ''));

        return [
            'hints' => array_slice($hints, 0, 6),
            // A search page reopened with its own query (e.g. after "Change search") shows it again.
            'search' => Search::fromQuery($context->query),
            'today' => (new \DateTimeImmutable('today', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d'),
        ];
    }
}
