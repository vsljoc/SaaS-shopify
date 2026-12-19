<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use Illuminate\Support\Str;

/**
 * A restaurant's printed menu: dishes with a price at the end of a dotted line, a veg / non-veg
 * mark and a small label, grouped under their part of the menu (Starters, Mains…). Dishes that name
 * a menu ("Lunch", or "Lunch, Dinner" for both) get buttons that show one menu at a time
 * ([data-sf-menu] in storefront.js); without script the whole menu shows.
 */
final class MenuBoard extends SectionType
{
    public const DIETS = ['none' => 'No mark', 'veg' => 'Vegetarian', 'nonveg' => 'Non-vegetarian', 'egg' => 'Contains egg', 'vegan' => 'Vegan'];

    public function key(): string { return 'menu-board'; }

    public function name(): string { return 'Menu with prices'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Dishes with prices and veg or non-veg marks, in parts, with buttons for lunch and dinner.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small line above the heading (optional)', 60),
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading (optional)', 300),
            Field::range('columns', 'Columns on a computer', 1, 3, 2),
            Field::toggle('framed', 'Frame around the menu, like a printed card', false),
            Field::toggle('show_key', 'Explain the veg and non-veg marks', true),
            Field::text('all_label', 'First button label', 24)->default('Everything')->help('Buttons show when dishes name at least two menus, like Lunch and Dinner.'),
            Field::textarea('note', 'Small print under the menu (optional)', 300)->help('e.g. taxes, service charge and allergies.'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return ['dish' => ['name' => 'Dish', 'max' => 90, 'fields' => [
            Field::text('name', 'Dish', 80)->required(),
            Field::text('text', 'What is in it (optional)', 180),
            Field::text('price', 'Price', 30)->help('Write it as guests should read it, e.g. ₹420 or Half ₹380 / Full ₹690.'),
            Field::select('diet', 'Mark', self::DIETS),
            Field::text('part', 'Part of the menu', 40)->help('e.g. Starters. Dishes with the same words here stand together.'),
            Field::text('menus', 'Menus it is on, separated by commas (optional)', 60)->help('e.g. Lunch, Dinner. Leave it empty for a dish that is always there.'),
            Field::text('label', 'Small label (optional)', 24)->help("e.g. Chef's pick, New or Spicy."),
            Field::image('image', 'Small picture (optional)'),
        ]]];
    }

    public function defaults(): array
    {
        return ['heading' => 'Our menu', 'anchor' => 'menu', 'note' => 'Please tell us about any allergies before you order.'];
    }

    public function defaultBlocks(): array
    {
        $dish = static fn (string $part, string $name, string $text, string $price, string $diet): array => ['type' => 'dish', 'settings' => compact('part', 'name', 'text', 'price', 'diet')];

        return [
            $dish('Starters', 'Tandoori mushrooms', 'Hung curd, kasundi, charred onion', '₹320', 'veg'),
            $dish('Starters', 'Chicken tikka', 'Kashmiri chilli, mint chutney', '₹420', 'nonveg'),
            $dish('Mains', 'Dal makhani', 'Black lentils, cooked overnight', '₹380', 'veg'),
            $dish('Mains', 'Mutton curry', 'On the bone, with whole spices', '₹620', 'nonveg'),
        ];
    }

    /**
     * Dishes grouped by part in the order the parts first appear. Each keeps its block index ("i"),
     * so the words can be edited in place.
     */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $parts = [];
        $menus = [];
        $diets = [];
        foreach ($blocks as $i => $block) {
            $b = $block['settings'] ?? [];
            if (trim((string) ($b['name'] ?? '')) === '') {
                continue;
            }
            $on = [];
            foreach (explode(',', (string) ($b['menus'] ?? '')) as $menu) {
                $menu = trim($menu);
                $slug = Str::slug($menu);
                if ($slug !== '') {
                    $menus[$slug] ??= $menu;
                    $on[] = $slug;
                }
            }
            $diet = (string) ($b['diet'] ?? 'none');
            if ($diet !== 'none' && isset(self::DIETS[$diet])) {
                $diets[$diet] = self::DIETS[$diet];
            }
            $part = trim((string) ($b['part'] ?? ''));
            $key = mb_strtolower($part);
            $parts[$key] ??= ['name' => $part, 'dishes' => []];
            $parts[$key]['dishes'][] = ['i' => $i, 'menus' => array_values(array_unique($on)), 'diet' => isset($diets[$diet]) ? $diet : null] + $b;
        }

        return $parts === [] ? null : ['parts' => array_values($parts), 'menus' => count($menus) > 1 ? $menus : [], 'diets' => $diets];
    }
}
