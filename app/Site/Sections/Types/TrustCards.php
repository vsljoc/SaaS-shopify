<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Two to four small cards of proof side by side: a row of overlapping round pictures (partners,
 * guests) or stars, a large figure and a line ("4,10,000+ / stays booked this year"). A figure with
 * digits counts up from zero when it scrolls into view ([data-sf-count], storefront.js; the final
 * figure is in the page, so it reads right without script, in the editor and with reduced motion).
 */
final class TrustCards extends SectionType
{
    public function key(): string { return 'trust-cards'; }

    public function name(): string { return 'Trust cards'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Small cards with round pictures or stars, a figure that counts up and a line.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading (optional)', 120),
            Field::toggle('count_up', 'Count the figures up when they come into view', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'card' => [
                'name' => 'Card',
                'max' => 4,
                'fields' => [
                    Field::image('image_1', 'Round picture 1 (optional)'),
                    Field::image('image_2', 'Round picture 2 (optional)'),
                    Field::image('image_3', 'Round picture 3 (optional)'),
                    Field::image('image_4', 'Round picture 4 (optional)'),
                    Field::range('stars', 'Stars instead of pictures (0 for none)', 0, 5, 0),
                    Field::text('figure', 'Figure or short title', 40)->help('e.g. "4,10,000+" or "Guests love us". Digits count up.'),
                    Field::text('text', 'Line under it', 100),
                    Field::link('link', 'Link (optional)'),
                ],
            ],
        ];
    }

    public function defaultBlocks(): array
    {
        $card = fn (string $figure, string $text, int $stars = 0) => ['type' => 'card', 'settings' => ['image_1' => null, 'image_2' => null, 'image_3' => null, 'image_4' => null, 'stars' => $stars, 'figure' => $figure, 'text' => $text, 'link' => null]];

        return [
            $card('500+', 'hand-picked stays'),
            $card('1,20,000+', 'guests hosted'),
            $card('Guests love us', '4.8 average rating', 5),
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return $blocks === [] ? null : [];
    }
}
