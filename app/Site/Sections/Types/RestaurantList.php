<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Restaurants\RestaurantFilter;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * A grid of restaurant cards (picture, name, star rating with its count, cuisines, a note such as
 * "In-store price" or the delivery time, and up to two small offer tags), with cuisine buttons, a
 * search box and an order menu above it. The filter lives in the address (RestaurantFilter:
 * ?cuisine=biryani&q=nihari&sort=rating), so it works without script, a filtered link can be shared,
 * and a backend can later answer the same links. storefront.js filters on the page as visitors click
 * or type ([data-sf-restaurants]) and keeps the address in step.
 */
final class RestaurantList extends SectionType
{
    public const MAX = 24;

    public function key(): string { return 'restaurant-list'; }

    public function name(): string { return 'Restaurant list'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Restaurant cards with rating, cuisines and offer tags, filtered by cuisine buttons and a search box.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120)->required(),
            Field::textarea('text', 'Text under the heading (optional)', 240),
            Field::toggle('show_cuisines', 'Cuisine buttons above the list', true)->help('Made from the cuisines you write on the cards.'),
            Field::text('all_label', 'First button label', 24),
            Field::toggle('show_search', 'Search box', true),
            Field::text('search_hint', 'Search box hint', 60),
            Field::toggle('show_sort', 'Order menu (recommended, top rated, offers first)', false),
            Field::range('columns', 'Cards per row on wide screens', 2, 4, 3),
            Field::text('empty_text', 'Line when nothing matches', 120),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'restaurant' => [
                'name' => 'Restaurant',
                'max' => self::MAX,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('name', 'Name', 80)->required(),
                    Field::link('link', 'Card opens (optional)'),
                    Field::text('rating', 'Rating out of 5', 4)->help('e.g. 4.7. Leave empty for a new place.'),
                    Field::text('reviews', 'Number of ratings', 12)->help('e.g. 500+'),
                    Field::text('cuisines', 'Cuisines, separated by commas', 80)->help('e.g. Pakistani, Biryani. Each becomes a button above the list.'),
                    Field::text('note', 'Small note (optional)', 40)->help('e.g. In-store price or 25–35 min'),
                    Field::text('tag_1', 'Tag 1 (optional)', 30)->help('e.g. 15% off'),
                    Field::text('tag_2', 'Tag 2 (optional)', 30)->help('e.g. Free delivery'),
                    Field::text('badge', 'Label on the picture (optional)', 20)->help('e.g. Home chef or New'),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'All restaurants',
            'all_label' => 'All',
            'search_hint' => 'Search restaurants or dishes',
            'empty_text' => 'No restaurant matches yet. Try another cuisine or word.',
            'columns' => 3,
        ];
    }

    public function defaultBlocks(): array
    {
        $r = fn (string $name, string $rating, string $reviews, string $cuisines, string $tag1 = '', string $tag2 = '', string $note = '') => ['type' => 'restaurant', 'settings' => [
            'image' => null, 'name' => $name, 'link' => null, 'rating' => $rating, 'reviews' => $reviews, 'cuisines' => $cuisines,
            'note' => $note, 'tag_1' => $tag1, 'tag_2' => $tag2, 'badge' => '',
        ]];

        return [
            $r('Spice Route Kitchen', '4.7', '500+', 'North Indian, Biryani', '15% off', 'Free delivery'),
            $r('Tandoor House', '4.5', '200+', 'North Indian, Kebabs', '', 'Free delivery', '25–35 min'),
            $r('Dosa Corner', '4.6', '100+', 'South Indian', '10% off'),
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        if ($blocks === []) {
            return null;
        }

        $restaurants = [];
        $cuisines = [];
        foreach ($blocks as $i => $block) {
            $s = $block['settings'] ?? [];
            $name = trim((string) ($s['name'] ?? ''));
            if ($name === '' && ! $context->editing) {
                continue;
            }
            $own = [];
            foreach (explode(',', (string) ($s['cuisines'] ?? '')) as $label) {
                $label = trim($label);
                $slug = RestaurantFilter::slug($label);
                if ($slug !== '' && count($own) < 4) {
                    $own[$slug] = $label;
                    $cuisines[$slug] ??= $label;
                }
            }
            $rating = is_numeric($s['rating'] ?? null) ? round(max(0.0, min(5.0, (float) $s['rating'])), 1) : null;
            $restaurants[] = [
                'index' => $i,
                'name' => $name,
                'href' => $context->href($s['link'] ?? null),
                'image' => $context->image($s['image'] ?? null),
                'rating' => $rating,
                'reviews' => trim((string) ($s['reviews'] ?? '')),
                'cuisines' => $own,
                'note' => trim((string) ($s['note'] ?? '')),
                'tags' => array_values(array_filter([trim((string) ($s['tag_1'] ?? '')), trim((string) ($s['tag_2'] ?? ''))], fn ($t) => $t !== '')),
                'badge' => trim((string) ($s['badge'] ?? '')),
            ];
        }
        if ($restaurants === []) {
            return null;
        }

        // While editing, every card shows in the owner's order; otherwise the address picks.
        $filter = RestaurantFilter::fromQuery($context->editing ? [] : $context->query);
        if (! ($settings['show_cuisines'] ?? true) || ! array_key_exists($filter->cuisine, $cuisines)) {
            $filter = RestaurantFilter::fromQuery(['q' => $filter->q, 'sort' => $filter->sort]);
        }
        if (! ($settings['show_search'] ?? true) && $filter->q !== '') {
            $filter = RestaurantFilter::fromQuery(['cuisine' => $filter->cuisine, 'sort' => $filter->sort]);
        }

        $restaurants = $filter->order($restaurants);
        foreach ($restaurants as $n => $r) {
            $restaurants[$n]['shown'] = $filter->matches($r);
            $restaurants[$n]['offer'] = RestaurantFilter::hasOffer($r);
            $restaurants[$n]['haystack'] = RestaurantFilter::haystack($r);
        }

        return [
            'restaurants' => $restaurants,
            'cuisines' => array_slice($cuisines, 0, 14, true),
            'filter' => $filter,
            'shown' => count(array_filter($restaurants, fn ($r) => $r['shown'])),
        ];
    }
}
