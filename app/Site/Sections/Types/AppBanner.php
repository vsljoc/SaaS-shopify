<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * A rounded banner that sends visitors to the mobile app: a small square picture on the left (a QR
 * code or the app icon), a heading whose chosen words show in the accent colour, a line, App Store
 * and Google Play buttons, and an optional picture on the right that pops up and floats gently.
 * Hidden when it has neither a heading nor an app link.
 *
 * RULE: no template uses this section (App\Site\NoAppViews refuses it). It is only for owners who
 * have an app and add the banner to their own site.
 */
final class AppBanner extends SectionType
{
    public function key(): string { return 'app-banner'; }

    public function name(): string { return 'App banner'; }

    public function group(): string { return 'intro'; }

    public function description(): string { return 'A rounded banner with a QR code or icon, a heading, a line and App Store and Google Play buttons.'; }

    public function fields(): array
    {
        return [
            Field::image('code', 'Small square picture (QR code or app icon)'),
            Field::text('heading', 'Heading', 120)->required(),
            Field::text('highlight', 'Words in the accent colour (optional)', 40)->help('Write words that are in the heading, e.g. "mobile app".'),
            Field::text('text', 'Line under the heading', 160),
            Field::link('app_ios', 'App Store link'),
            Field::link('app_android', 'Google Play link'),
            Field::image('image', 'Picture on the right (optional)'),
            Field::toggle('float', 'Let the right picture float gently', true),
            Field::color('background', 'Banner colour'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'Get exclusive deals in our mobile app',
            'highlight' => 'mobile app',
            'text' => 'Quick checkout, live order tracking and app-only offers.',
            'float' => true,
        ];
    }

    /**
     * The heading split around the accent words: [before, highlighted, after], or the whole heading
     * as "before" when the words are not in it.
     */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $heading = trim((string) ($settings['heading'] ?? ''));
        $ios = $context->href($settings['app_ios'] ?? null);
        $android = $context->href($settings['app_android'] ?? null);
        if ($heading === '' && ! $ios && ! $android) {
            return null;
        }

        $mark = trim((string) ($settings['highlight'] ?? ''));
        $at = $mark !== '' ? mb_stripos($heading, $mark) : false;
        $parts = $at === false
            ? [$heading, '', '']
            : [mb_substr($heading, 0, $at), mb_substr($heading, $at, mb_strlen($mark)), mb_substr($heading, $at + mb_strlen($mark))];

        return ['parts' => $parts];
    }
}
