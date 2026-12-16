<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Edge-to-edge pictures that take turns, each with its own small line, heading, text and button.
 * storefront.js runs it (arrows, swipe, dots with a progress line, autoplay with a pause button);
 * without script the slides sit side by side in a strip that scrolls.
 */
final class Slideshow extends SectionType
{
    public function key(): string { return 'slideshow'; }

    public function name(): string { return 'Slideshow'; }

    public function group(): string { return 'intro'; }

    public function description(): string { return 'Full-width pictures that take turns, each with a heading and a button.'; }

    public function fields(): array
    {
        return [
            Field::select('height', 'Height', ['full' => 'Fill the screen', 'large' => 'Large', 'medium' => 'Medium'], 'full'),
            Field::range('autoplay', 'Next slide after (seconds, 0 = only by hand)', 0, 12, 6),
            Field::select('transition', 'Change', ['fade' => 'Fade', 'slide' => 'Slide across'], 'fade'),
            Field::toggle('zoom', 'Slowly zoom the pictures', true),
            Field::text('video', 'Background video for the first slide (MP4 address, optional)', 500)->help('An https address ending in .mp4 or .webm. It plays muted and on repeat behind the first slide, whose picture shows until it starts, in the editor, on data saver and for visitors who prefer less motion.'),
            Field::range('overlay', 'Darken the pictures (%)', 0, 80, 35, 5)->help('Keeps the words readable on a bright picture.'),
            Field::select('align', 'Text position', ['bottom-left' => 'Bottom left', 'center' => 'Centre'], 'bottom-left'),
            Field::select('pager', 'Slide markers', ['dots' => 'Dots that fill', 'numbers' => 'Numbers down the side (01, 02 …)'], 'dots'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'slide' => [
                'name' => 'Slide',
                'max' => 6,
                'fields' => [
                    Field::image('image', 'Picture'),
                    Field::text('eyebrow', 'Small line above the heading', 80),
                    Field::text('heading', 'Heading', 100),
                    Field::text('subline', 'Small line under the heading (optional)', 80)->help('Spaced capitals, e.g. a place: Lakeside Farm, Nashik.'),
                    Field::textarea('text', 'Text', 240),
                    Field::text('button_label', 'Button label (optional)', 40),
                    Field::link('button_link', 'Button link'),
                    Field::range('focus_x', 'Focal point across (%)', 0, 100, 50),
                    Field::range('focus_y', 'Focal point down (%)', 0, 100, 50),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['height' => 'full', 'autoplay' => 6];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'slide', 'settings' => ['image' => null, 'eyebrow' => 'New this season', 'heading' => 'Say what is new in a few words', 'text' => 'One sentence that makes visitors want to see more.', 'button_label' => 'Discover', 'button_link' => null]],
            ['type' => 'slide', 'settings' => ['image' => null, 'eyebrow' => '', 'heading' => 'A second story to tell', 'text' => '', 'button_label' => '', 'button_link' => null]],
        ];
    }

    public function validate(array $settings): array
    {
        $video = trim((string) ($settings['video'] ?? ''));
        if ($video !== '' && self::videoUrl($video) === null) {
            return ['video' => 'Use an https address of an MP4 or WebM file, like https://example.com/hotel.mp4.'];
        }

        return [];
    }

    /** The background video address when it is an https MP4/WebM file, else null. */
    public static function videoUrl(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || ! filter_var($value, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($value), 'https://')) {
            return null;
        }

        return preg_match('/\.(mp4|webm)$/i', (string) parse_url($value, PHP_URL_PATH)) ? $value : null;
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return $blocks === [] ? null : [];
    }
}
