<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Words on one side (a small label, heading, a short list and a button), pictures that take turns
 * on the other, e.g. an app's screens or a product from several sides. It shares the slideshow's
 * script ([data-sf-slideshow]): dots, swipe, autoplay with a pause button.
 */
final class Showcase extends SectionType
{
    public function key(): string { return 'showcase'; }

    public function name(): string { return 'Showcase'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'A heading, a short list and a button beside pictures that take turns.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small label above the heading', 40),
            Field::text('heading', 'Heading', 120),
            Field::text('subheading', 'Line under the heading', 160),
            Field::richtext('body', 'Text or list', 2000)->help('A bulleted list shows with check marks.'),
            Field::text('button_label', 'Button label (optional)', 40),
            Field::link('button_link', 'Button link'),
            Field::select('image_side', 'Pictures', ['right' => 'On the right', 'left' => 'On the left']),
            Field::range('autoplay', 'Next picture after (seconds, 0 = only by hand)', 0, 12, 4),
            Field::color('background', 'Panel behind the pictures')->help('A soft wash of the colour you pick.'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'picture' => [
                'name' => 'Picture',
                'max' => 8,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('caption', 'Caption (optional)', 120),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => 'Free',
            'heading' => 'Everything in one place',
            'subheading' => 'Say in one line what visitors get.',
            'body' => '<ul><li>The first thing they can do</li><li>The second thing</li><li>The third thing</li></ul>',
            'button_label' => 'Get started',
            'autoplay' => 4,
        ];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'picture', 'settings' => ['image' => null, 'caption' => 'Show one screen or view at a time']],
            ['type' => 'picture', 'settings' => ['image' => null, 'caption' => 'Each with a short caption']],
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return [];
    }
}
