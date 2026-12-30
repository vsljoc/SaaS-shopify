<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** The colours and words of one chatbot window. Any brand colour works: text colours are picked to stay readable. */
final class WidgetLook
{
    public const THEMES = ['teal' => '#075b50', 'blue' => '#174c94', 'plum' => '#6c306d'];

    public const LAUNCHER = 'Chat with us';

    /** @return array{accent: string, on: string, text: string, soft: string} */
    public static function colours(object $deployment): array
    {
        $accent = strtolower((string) ($deployment->accent ?? ''));
        if (! preg_match('/\A#[0-9a-f]{6}\z/', $accent)) {
            $accent = self::THEMES[$deployment->theme ?? 'teal'] ?? self::THEMES['teal'];
        }
        $rgb = self::rgb($accent);
        // Accent-coloured text on white is darkened until it is readable; a yellow brand colour stays yellow behind dark text.
        $text = $rgb;
        while (self::contrast($text, [255, 255, 255]) < 4.5) {
            $text = array_map(fn ($c) => (int) floor($c * 0.92), $text);
        }

        return [
            'accent' => $accent,
            'on' => self::contrast($rgb, [255, 255, 255]) >= self::contrast($rgb, [23, 43, 54]) ? '#ffffff' : '#172b36',
            'text' => self::hex($text),
            'soft' => self::hex(array_map(fn ($c) => (int) round($c * 0.09 + 255 * 0.91), $rgb)),
        ];
    }

    public static function title(object $deployment): string
    {
        return trim((string) ($deployment->title ?? '')) ?: $deployment->name;
    }

    public static function subtitle(object $deployment): string
    {
        return trim((string) ($deployment->subtitle ?? '')) ?: ($deployment->ai_replies ? 'AI assistant · a person can take over' : 'We reply here as soon as we can');
    }

    /** What the button on the website needs before anyone opens the chat. Nothing private. */
    public static function launcher(object $deployment): array
    {
        $c = self::colours($deployment);

        return ['label' => trim((string) ($deployment->launcher_label ?? '')) ?: self::LAUNCHER, 'position' => $deployment->position === 'left' ? 'left' : 'right', 'accent' => $c['accent'], 'on' => $c['on']];
    }

    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(substr($hex, 1), 2));
    }

    private static function hex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', $rgb);
    }

    /** WCAG contrast ratio, 1 to 21. */
    private static function contrast(array $a, array $b): float
    {
        $light = function (array $rgb): float {
            [$r, $g, $b] = array_map(fn ($c) => ($c /= 255) <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
