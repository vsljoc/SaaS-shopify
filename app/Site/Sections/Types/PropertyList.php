<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Properties\PropertyFilter;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Homes, shops and plots for sale or rent: picture, price, place and size, with buy or rent,
 * bedroom, budget and word filters (App\Site\Properties\PropertyFilter; a GET form without script,
 * [data-sf-properties] in storefront.js with it). Each card's button opens the owner's form page and
 * tells the form which property it is about (RenderContext::hrefAbout), so the message under Leads
 * names it. A sold or rented home can stay on show without its buttons.
 */
final class PropertyList extends SectionType
{
    public const MAX = 40;

    public function key(): string { return 'property-list'; }

    public function name(): string { return 'Property list'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Homes to buy or rent with price, place and size, filters, and a button that asks about that home.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120)->required(),
            Field::textarea('text', 'Text under the heading (optional)', 300),
            Field::toggle('show_filters', 'Filters above the list', true)->help('Buy or rent, bedrooms, budget and words. Only choices that fit your properties are offered.'),
            Field::range('columns', 'Cards per row on a computer', 2, 3, 3),
            Field::text('button_label', 'Button on each card', 30)->default('Book a visit'),
            Field::link('button_link', 'That button opens')->help('Choose the page with your form. The form then says which property it is about.'),
            Field::text('whatsapp', 'WhatsApp number (optional)', 20)->help('With the country code. Adds a WhatsApp button to each card, with the property already in the message.'),
            Field::text('empty_text', 'Line when nothing matches', 160),
            Field::text('empty_label', 'Button when nothing matches (optional)', 40)->help('Opens the same page, e.g. "Tell us what you need".'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return ['property' => ['name' => 'Property', 'max' => self::MAX, 'fields' => [
            Field::image('image', 'Picture'),
            Field::text('title', 'Title', 80)->help('e.g. 3 BHK with a garden.')->required(),
            Field::text('place', 'Place', 80)->help('e.g. Baner, Pune.'),
            Field::select('deal', 'For', ['sale' => 'Sale', 'rent' => 'Rent']),
            Field::text('price', 'Price', 40)->help('e.g. ₹1.35 crore, ₹85 lakh or ₹42,000 a month. The budget filter reads the amount from it.'),
            Field::range('beds', 'Bedrooms (0 for a plot, shop or office)', 0, 10, 2),
            Field::range('baths', 'Bathrooms (0: not shown)', 0, 10, 0),
            Field::text('area', 'Size (optional)', 40)->help('e.g. 1,240 sq ft.'),
            Field::text('label', 'Label on the picture (optional)', 24)->help('e.g. New, Ready to move or Sold.'),
            Field::toggle('taken', 'Sold or rented: keep it on show, hide its buttons', false),
            Field::textarea('text', 'More about it (optional)', 600),
            Field::textarea('points', 'Checklist (optional, one point per line)', 600),
            Field::image('image_2', 'Second picture, like a floor plan (optional)'),
        ]]];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'Homes on our list', 'anchor' => 'homes',
            'empty_text' => 'Nothing on the list fits that today.', 'empty_label' => 'Tell us what you need',
        ];
    }

    public function defaultBlocks(): array
    {
        $home = static fn (string $title, string $place, string $deal, string $price, int $beds, string $area): array => ['type' => 'property', 'settings' => compact('title', 'place', 'deal', 'price', 'beds', 'area')];

        return [
            $home('3 BHK with a garden', 'Old town', 'sale', '₹1.35 crore', 3, '1,640 sq ft'),
            $home('Sunny 2 BHK, third floor', 'Near the station', 'rent', '₹28,000 a month', 2, '980 sq ft'),
            $home('Corner plot', 'Ring road', 'sale', '₹62 lakh', 0, '2,400 sq ft'),
        ];
    }

    public function validate(array $settings): array
    {
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));

        return $digits !== '' && (strlen($digits) < 8 || strlen($digits) > 15)
            ? ['whatsapp' => 'Enter the WhatsApp number with its country code (8 to 15 digits).'] : [];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));
        $digits = strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
        $properties = [];
        foreach ($blocks as $i => $block) {
            $s = $block['settings'] ?? [];
            $get = static fn (string $key): string => trim((string) ($s[$key] ?? ''));
            if ($get('title') === '' && ! $context->editing) {
                continue;
            }
            $about = $get('title').($get('place') !== '' ? ', '.$get('place') : '');
            $open = empty($s['taken']);
            $beds = (int) ($s['beds'] ?? 0);
            $deal = $get('deal') === 'rent' ? 'rent' : 'sale';
            $properties[] = [
                'i' => $i, 'title' => $get('title'), 'place' => $get('place'), 'deal' => $deal, 'price' => $get('price'),
                'amount' => PropertyFilter::amount($get('price')), 'beds' => $beds, 'baths' => (int) ($s['baths'] ?? 0),
                'area' => $get('area'), 'label' => $get('label'), 'text' => $get('text'), 'open' => $open,
                'points' => array_values(array_filter(array_map('trim', preg_split('/\R/', $get('points')) ?: []), static fn ($l) => $l !== '')),
                'image' => $context->image($s['image'] ?? null), 'image_2' => $context->image($s['image_2'] ?? null),
                'href' => $open ? $context->hrefAbout($settings['button_link'] ?? null, $about) : null,
                'whatsapp' => $open && $digits !== '' ? 'https://wa.me/'.$digits.'?text='.rawurlencode('Hello! Is this still available? '.$about.($get('price') !== '' ? ' ('.$get('price').')' : '')) : null,
                'find' => mb_strtolower(implode(' ', [$about, $get('label'), $get('area'), $get('points'), $beds > 0 ? $beds.' bhk '.$beds.'bhk' : '', $deal === 'rent' ? 'rent' : 'sale buy'])),
            ];
        }
        if ($properties === []) {
            return null;
        }

        // While editing, every card shows in the owner's order.
        $filter = PropertyFilter::fromQuery($context->editing || empty($settings['show_filters']) ? [] : $context->query);
        $deals = array_values(array_unique(array_column($properties, 'deal')));
        $beds = array_values(array_unique(array_filter(array_map(static fn (int $n) => min(4, $n), array_column($properties, 'beds')))));
        sort($beds);
        foreach ($properties as $n => $p) {
            $properties[$n] += ['order' => $n, 'shown' => $filter->matches($p)];
        }

        return [
            'properties' => $filter->sort($properties), 'filter' => $filter,
            'shown' => count(array_filter($properties, static fn ($p) => $p['shown'])),
            'deals' => count($deals) > 1 ? PropertyFilter::DEALS : [], 'beds' => count($beds) > 1 ? $beds : [],
            'budgets' => PropertyFilter::budgets($properties),
            'ask' => $context->href($settings['button_link'] ?? null),
        ];
    }
}
