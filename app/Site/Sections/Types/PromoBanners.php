<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Two or three offer banners side by side (a menu, a combo, a festival offer), each a picture with
 * a few words and a button. The picture leans in when the banner is pointed at (CSS, not while
 * editing or with reduced motion).
 */
final class PromoBanners extends SectionType
{
    public function key(): string { return 'promo-banners'; }

    public function name(): string { return 'Promo banners'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'Two or three offer banners side by side, each with a button.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading (optional)', 120),
            Field::range('height', 'Banner height (px)', 180, 480, 280, 10),
            Field::range('overlay', 'Darken the pictures (%)', 0, 80, 25, 5)->help('Keeps white words readable on a bright picture.'),
            Field::select('align', 'Text position', ['left' => 'Left', 'center' => 'Centre']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'banner' => [
                'name' => 'Banner',
                'max' => 3,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('eyebrow', 'Small line above the heading', 60),
                    Field::text('heading', 'Heading', 80),
                    Field::text('text', 'Line under the heading', 120),
                    Field::text('button_label', 'Button label (optional)', 30),
                    Field::link('button_link', 'Button link')->help('The whole banner opens it.'),
                    Field::color('color', 'Colour without a picture'),
                ],
            ],
        ];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'banner', 'settings' => ['image' => null, 'eyebrow' => 'This week', 'heading' => 'Your offer in a few words', 'text' => '', 'button_label' => 'Order now', 'button_link' => null, 'color' => 'ink']],
            ['type' => 'banner', 'settings' => ['image' => null, 'eyebrow' => '', 'heading' => 'A second offer', 'text' => '', 'button_label' => 'Order now', 'button_link' => null, 'color' => 'accent']],
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return $blocks === [] ? null : [];
    }
}
