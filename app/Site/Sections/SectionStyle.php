<?php

declare(strict_types=1);

namespace App\Site\Sections;

use App\Site\Fonts;
use App\Support\Contrast;

/**
 * Section and site style documents (design/notes/STYLE.md). validate() normalises a style and
 * drops defaults (an unstyled section gets []); attributes() turns it into the wrapper's classes
 * and CSS variables. resources/js/section-style.js is the editor's port of attributes(): keep the
 * two in step (same classes, same variables, same order).
 */
final class SectionStyle
{
    private const HEX = '/^#[0-9a-f]{6}$/';

    private const POSITIONS = ['center', 'top', 'bottom', 'left', 'right'];

    /** Site style "Animation on scroll": how sections and their cards enter the screen (none when unset). */
    public const MOTIONS = ['fade-up', 'fade', 'zoom'];

    /** Site style "Badge on products on sale": the corner label of a product card with an MRP (none when unset). */
    public const CARD_BADGES = ['sale', 'off', 'hot'];

    /** Site style "Product cards" shapes: rounded corners, or an arch (round top). */
    public const CARD_SHAPES = ['rounded', 'arch'];

    /** Site style "Section headings": a fine line before section headings, beside their text, or on both sides (plain when unset). */
    public const HEADING_LINES = ['before', 'split', 'sides'];

    /** @var array<string, string> path => message */
    private array $errors = [];

    /**
     * @param  callable(mixed): (int|string|null)  $image  normalises an image value (null = invalid/empty)
     * @param  bool  $header  the header global: only text, type and a background colour
     * @return array{0: array, 1: array<string, string>} [normalised style, errors by path under style.]
     */
    public function validate(mixed $input, callable $image, bool $header = false): array
    {
        $this->errors = [];
        if ($input === null || $input === [] || $input === '') {
            return [[], []];
        }
        if (! is_array($input)) {
            return [[], ['style' => 'The style is not in the expected shape.']];
        }
        $out = [];

        $bg = is_array($input['background'] ?? null) ? $input['background'] : [];
        $type = is_string($bg['type'] ?? null) ? $bg['type'] : 'none';
        if (! in_array($type, ['none', 'color', 'gradient', 'image'], true) || ($header && ! in_array($type, ['none', 'color'], true))) {
            $this->errors['background.type'] = $header ? 'The header can have a background colour only.' : 'Choose none, colour, gradient or picture.';
            $type = 'none';
        }
        if ($type === 'color') {
            $color = $this->hex($bg['color'] ?? null, 'background.color', 'Background colour', true);
            if ($color !== null) {
                $out['background'] = ['type' => 'color', 'color' => $color];
            }
        } elseif ($type === 'gradient') {
            $g = is_array($bg['gradient'] ?? null) ? $bg['gradient'] : [];
            $from = $this->hex($g['from'] ?? null, 'background.gradient.from', 'Gradient start colour', true);
            $to = $this->hex($g['to'] ?? null, 'background.gradient.to', 'Gradient end colour', true);
            $kind = ($g['kind'] ?? 'linear') === 'radial' ? 'radial' : 'linear';
            $angle = $this->int($g['angle'] ?? 135, 0, 360, 'background.gradient.angle', 'The angle') ?? 135;
            if ($from !== null && $to !== null) {
                $out['background'] = ['type' => 'gradient', 'gradient' => ['from' => $from, 'to' => $to, 'angle' => $angle, 'kind' => $kind]];
            }
        } elseif ($type === 'image') {
            $picture = $image($bg['image'] ?? null);
            if ($picture === null) {
                $this->errors['background.image'] = 'Choose a picture for the background.';
            } else {
                $overlay = is_array($bg['overlay'] ?? null) ? $bg['overlay'] : [];
                $out['background'] = [
                    'type' => 'image',
                    'image' => $picture,
                    'size' => ($bg['size'] ?? 'cover') === 'contain' ? 'contain' : 'cover',
                    'position' => in_array($bg['position'] ?? null, self::POSITIONS, true) ? $bg['position'] : 'center',
                    'fixed' => filter_var($bg['fixed'] ?? false, FILTER_VALIDATE_BOOL),
                    'overlay' => [
                        'color' => $this->hex($overlay['color'] ?? '#000000', 'background.overlay.color', 'Overlay colour') ?? '#000000',
                        'opacity' => $this->int($overlay['opacity'] ?? 0, 0, 90, 'background.overlay.opacity', 'Overlay strength') ?? 0,
                    ],
                ];
            }
        }

        $text = is_array($input['text'] ?? null) ? $input['text'] : [];
        $textOut = [];
        if (($text['color'] ?? 'auto') !== 'auto' && ($text['color'] ?? null) !== null && ($text['color'] ?? '') !== '') {
            $textOut['color'] = $this->hex($text['color'], 'text.color', 'Text colour');
        }
        foreach (['heading' => 'Heading colour', 'accent' => 'Button and link colour'] as $key => $label) {
            if (($text[$key] ?? null) !== null && ($text[$key] ?? '') !== '') {
                $textOut[$key] = $this->hex($text[$key], 'text.'.$key, $label);
            }
        }
        if (isset($text['align']) && $text['align'] !== '' && $text['align'] !== 'default') {
            if (in_array($text['align'], ['left', 'center', 'right'], true)) {
                $textOut['align'] = $text['align'];
            } else {
                $this->errors['text.align'] = 'Choose left, centre or right.';
            }
        }
        $textOut = array_filter($textOut, static fn ($v) => $v !== null);
        if ($textOut !== []) {
            $out['text'] = $textOut;
        }

        $t = is_array($input['type'] ?? null) ? $input['type'] : [];
        $typeOut = [];
        foreach (['heading_font', 'body_font'] as $key) {
            if (($t[$key] ?? null) !== null && ($t[$key] ?? '') !== '') {
                if (Fonts::exists($t[$key])) {
                    $typeOut[$key] = $t[$key];
                } else {
                    $this->errors['type.'.$key] = 'Choose one of the fonts shown.';
                }
            }
        }
        $ranges = [
            'heading_size' => [16, 120, 'Heading size'], 'body_size' => [12, 24, 'Text size'],
            'heading_spacing' => [-5, 20, 'Letter spacing'], 'line_height' => [110, 200, 'Line height'],
        ];
        foreach ($ranges as $key => [$min, $max, $label]) {
            if (($t[$key] ?? null) !== null && ($t[$key] ?? '') !== '') {
                $value = $this->int($t[$key], $min, $max, 'type.'.$key, $label);
                if ($value !== null) {
                    $typeOut[$key] = $value;
                }
            }
        }
        if (($t['heading_weight'] ?? null) !== null && ($t['heading_weight'] ?? '') !== '') {
            $weight = $this->int($t['heading_weight'], 300, 900, 'type.heading_weight', 'Heading weight');
            if ($weight !== null) {
                $typeOut['heading_weight'] = (int) (round($weight / 100) * 100);
            }
        }
        if (in_array($t['heading_case'] ?? null, ['upper', 'none'], true)) {
            $typeOut['heading_case'] = $t['heading_case'];
        }
        if ($typeOut !== []) {
            $out['type'] = $typeOut;
        }

        if (! $header) {
            $s = is_array($input['spacing'] ?? null) ? $input['spacing'] : [];
            $spacing = [];
            foreach (['top' => 'Space above', 'bottom' => 'Space below'] as $key => $label) {
                if (($s[$key] ?? null) !== null && ($s[$key] ?? '') !== '') {
                    $value = $this->int($s[$key], 0, 240, 'spacing.'.$key, $label);
                    if ($value !== null) {
                        $spacing[$key] = $value;
                    }
                }
            }
            if (in_array($s['width'] ?? null, ['narrow', 'wide', 'full'], true)) {
                $spacing['width'] = $s['width'];
            }
            if (($s['radius'] ?? null) !== null && ($s['radius'] ?? '') !== '') {
                $radius = $this->int($s['radius'], 0, 32, 'spacing.radius', 'Corner radius');
                if ($radius !== null) {
                    $spacing['radius'] = $radius;
                }
            }
            if ($spacing !== []) {
                $out['spacing'] = $spacing;
            }

            $v = is_array($input['visibility'] ?? null) ? $input['visibility'] : [];
            $hidden = [];
            foreach (['phone', 'tablet', 'desktop'] as $device) {
                if (array_key_exists($device, $v) && ! filter_var($v[$device], FILTER_VALIDATE_BOOL)) {
                    $hidden[$device] = false;
                }
            }
            if (count($hidden) === 3) {
                $this->errors['visibility'] = 'Show the section on at least one kind of screen, or hide the section instead.';
            } elseif ($hidden !== []) {
                $out['visibility'] = $hidden;
            }
        }

        return [$out, $this->errors];
    }

    /**
     * The wrapper's classes and CSS variables for a normalised style (STYLE.md §2), and the font
     * keys it needs.
     *
     * @param  callable(mixed): ?array  $image  resolves an image value to {url, …} or null
     * @return array{classes: list<string>, vars: array<string, string>, fonts: list<string>}
     */
    public static function attributes(array $style, callable $image): array
    {
        $classes = [];
        $vars = [];
        $fonts = [];
        $ground = null;
        $bg = $style['background'] ?? null;
        if (is_array($bg)) {
            if ($bg['type'] === 'color') {
                $classes[] = 'sf-sx--bg';
                $vars['--sx-bg'] = $bg['color'];
                $vars['--canvas'] = $bg['color'];
                $ground = $bg['color'];
            } elseif ($bg['type'] === 'gradient') {
                $g = $bg['gradient'];
                $classes[] = 'sf-sx--bg';
                $vars['--sx-bg'] = $g['kind'] === 'radial'
                    ? 'radial-gradient(circle at center, '.$g['from'].', '.$g['to'].')'
                    : 'linear-gradient('.$g['angle'].'deg, '.$g['from'].', '.$g['to'].')';
                $vars['--canvas'] = $g['from'];
                $ground = $g['from'];
            } elseif ($bg['type'] === 'image') {
                $resolved = $image($bg['image'] ?? null);
                if (is_array($resolved) && is_string($resolved['url'] ?? null) && $resolved['url'] !== '') {
                    $classes[] = 'sf-sx--bg';
                    $classes[] = 'sf-sx--img';
                    if ($bg['fixed'] ?? false) {
                        $classes[] = 'sf-sx--fixed';
                    }
                    $opacity = (int) ($bg['overlay']['opacity'] ?? 0);
                    $overlay = (string) ($bg['overlay']['color'] ?? '#000000');
                    $vars['--sx-bg'] = 'url("'.str_replace(['"', '\\', "\n", "\r"], '', $resolved['url']).'")';
                    $vars['--sx-bg-size'] = $bg['size'] ?? 'cover';
                    $vars['--sx-bg-pos'] = $bg['position'] ?? 'center';
                    $vars['--sx-overlay'] = $opacity > 0 ? self::rgba($overlay, $opacity / 100) : 'rgba(0,0,0,0)';
                    if ($opacity >= 40) {
                        $vars['--canvas'] = $overlay;
                        $ground = $overlay;
                    } else {
                        $ground = '#000000'; // a picture with a light overlay counts as a dark ground
                    }
                }
            }
        }

        $text = is_array($style['text'] ?? null) ? $style['text'] : [];
        if (isset($text['color'])) {
            $classes[] = 'sf-sx--ink';
            $vars['--ink'] = $text['color'];
        } elseif ($ground !== null && Contrast::luminance($ground) < 0.4) {
            $classes[] = 'sf-sx--ink';
            $vars['--ink'] = '#ffffff';
        }
        if (isset($text['heading'])) {
            $classes[] = 'sf-sx--hc';
            $vars['--sx-heading'] = $text['heading'];
        }
        if (isset($text['accent'])) {
            $vars['--accent'] = $text['accent'];
            $vars['--accent-ink'] = Contrast::ratio($text['accent'], '#ffffff') >= Contrast::AA ? '#ffffff' : '#111111';
        }
        if (isset($text['align'])) {
            $classes[] = 'sf-sx--align-'.$text['align'];
        }

        $type = is_array($style['type'] ?? null) ? $style['type'] : [];
        if (isset($type['heading_font']) && ($stack = Fonts::stack($type['heading_font']))) {
            $vars['--font-display'] = $stack;
            $fonts[] = $type['heading_font'];
        }
        if (isset($type['body_font']) && ($stack = Fonts::stack($type['body_font']))) {
            $vars['--font-text'] = $stack;
            $fonts[] = $type['body_font'];
        }
        if (isset($type['heading_size'])) {
            $classes[] = 'sf-sx--hs';
            $vars['--sx-h'] = $type['heading_size'].'px';
        }
        if (isset($type['heading_weight'])) {
            $vars['--display-weight'] = (string) $type['heading_weight'];
        }
        if (isset($type['heading_case'])) {
            $vars['--display-case'] = $type['heading_case'] === 'upper' ? 'uppercase' : 'none';
        }
        if (isset($type['heading_spacing'])) {
            $vars['--display-track'] = self::number($type['heading_spacing'] / 100).'em';
        }
        if (isset($type['body_size'])) {
            $classes[] = 'sf-sx--bs';
            $vars['--sx-b'] = $type['body_size'].'px';
        }
        if (isset($type['line_height'])) {
            $classes[] = 'sf-sx--lh';
            $vars['--sx-lh'] = self::number($type['line_height'] / 100);
        }

        $spacing = is_array($style['spacing'] ?? null) ? $style['spacing'] : [];
        if (isset($spacing['top'])) {
            $classes[] = 'sf-sx--pt';
            $vars['--sx-pt'] = $spacing['top'].'px';
        }
        if (isset($spacing['bottom'])) {
            $classes[] = 'sf-sx--pb';
            $vars['--sx-pb'] = $spacing['bottom'].'px';
        }
        if (isset($spacing['width'])) {
            $classes[] = 'sf-sx--w-'.$spacing['width'];
        }
        if (isset($spacing['radius'])) {
            $vars['--radius'] = $spacing['radius'].'px';
        }

        foreach (['phone', 'tablet', 'desktop'] as $device) {
            if (($style['visibility'][$device] ?? true) === false) {
                $classes[] = 'sf-sx--hide-'.$device;
            }
        }

        return ['classes' => $classes, 'vars' => $vars, 'fonts' => $fonts];
    }

    /** "--a:1;--b:2" from variables; values are built from validated parts only. */
    public static function inline(array $vars): string
    {
        $parts = [];
        foreach ($vars as $name => $value) {
            $parts[] = $name.':'.$value;
        }

        return implode(';', $parts);
    }

    /**
     * Site style (theme.style, STYLE.md §4).
     *
     * @return array{0: array, 1: array<string, string>}
     */
    public function validateSite(mixed $input): array
    {
        $this->errors = [];
        if (! is_array($input) || $input === []) {
            return [[], []];
        }
        $out = [];
        $palette = is_array($input['palette'] ?? null) ? array_filter($input['palette'], static fn ($v) => $v !== null && $v !== '') : [];
        if ($palette !== []) {
            $colors = [];
            foreach (['canvas' => 'Background', 'ink' => 'Text', 'accent' => 'Accent', 'surface' => 'Cards'] as $role => $label) {
                $colors[$role] = $this->hex($palette[$role] ?? null, 'palette.'.$role, $label.' colour', true);
            }
            if (! in_array(null, $colors, true)) {
                $out['palette'] = $colors;
            }
        }
        foreach (['heading_font', 'body_font'] as $key) {
            if (($input[$key] ?? null) !== null && ($input[$key] ?? '') !== '') {
                if (Fonts::exists($input[$key])) {
                    $out[$key] = $input[$key];
                } else {
                    $this->errors[$key] = 'Choose one of the fonts shown.';
                }
            }
        }
        foreach (['base_size' => [14, 20, 'Text size'], 'radius' => [0, 24, 'Corner radius']] as $key => [$min, $max, $label]) {
            if (($input[$key] ?? null) !== null && ($input[$key] ?? '') !== '') {
                $value = $this->int($input[$key], $min, $max, $key, $label);
                if ($value !== null) {
                    $out[$key] = $value;
                }
            }
        }
        if (in_array($input['button'] ?? null, ['pill', 'square'], true)) {
            $out['button'] = $input['button'];
        }
        if (in_array($input['motion'] ?? null, self::MOTIONS, true)) {
            $out['motion'] = $input['motion'];
        }
        if (in_array($input['card_badge'] ?? null, self::CARD_BADGES, true)) {
            $out['card_badge'] = $input['card_badge'];
        }
        if (($input['quick_add'] ?? null) === true) {
            $out['quick_add'] = true;
        }
        if (in_array($input['card_shape'] ?? null, self::CARD_SHAPES, true)) {
            $out['card_shape'] = $input['card_shape'];
        }
        if (is_string($input['featured_label'] ?? null) && trim(strip_tags($input['featured_label'])) !== '') {
            $out['featured_label'] = mb_substr(trim(strip_tags($input['featured_label'])), 0, 20);
        }
        if (in_array($input['heading_line'] ?? null, self::HEADING_LINES, true)) {
            $out['heading_line'] = $input['heading_line'];
        }

        return [$out, $this->errors];
    }

    /**
     * Body classes and variables for the site style.
     *
     * @return array{classes: list<string>, vars: array<string, string>, fonts: list<string>}
     */
    public static function siteAttributes(array $site): array
    {
        $classes = [];
        $vars = [];
        $fonts = [];
        if (is_array($site['palette'] ?? null)) {
            foreach (['canvas', 'ink', 'accent', 'surface'] as $role) {
                $vars['--'.$role] = $site['palette'][$role];
            }
            if (Contrast::luminance($site['palette']['canvas']) < 0.18) {
                $classes[] = 'sf-dark'; // date pickers, lists and scroll bars drawn for a dark page
            }
            $vars['--accent-ink'] = Contrast::ratio($site['palette']['accent'], '#ffffff') >= Contrast::AA ? '#ffffff' : '#111111';
        }
        foreach (['heading_font' => '--font-display', 'body_font' => '--font-text'] as $key => $var) {
            if (isset($site[$key]) && ($stack = Fonts::stack($site[$key]))) {
                $vars[$var] = $stack;
                $fonts[] = $site[$key];
            }
        }
        // A heading font that comes in one weight is not thickened by the browser, and heavy display,
        // handwriting and Hindi letters are not pushed together.
        if (Fonts::oneWeight($site['heading_font'] ?? null)) {
            $vars['--display-weight'] = '400';
            $vars['--title-weight'] = '400';
        }
        if (Fonts::capitalsOnly($site['heading_font'] ?? null)) {
            $vars['--font-book'] = 'var(--font-text)';
        }
        if (Fonts::needsRoom($site['heading_font'] ?? null)) {
            $vars['--display-track'] = '0em';
        }
        if (isset($site['base_size'])) {
            $classes[] = 'sf-base-size';
            $vars['--sx-base'] = $site['base_size'].'px';
        }
        if (isset($site['radius'])) {
            $vars['--radius'] = $site['radius'].'px';
        }
        if (isset($site['button'])) {
            $classes[] = 'sf-btn-'.$site['button'];
        }
        if (in_array($site['motion'] ?? null, self::MOTIONS, true)) {
            $classes[] = 'sf-motion--'.$site['motion'];
        }
        if (($site['quick_add'] ?? false) === true) {
            $classes[] = 'sf-quick-add';
        }
        if (in_array($site['card_shape'] ?? null, self::CARD_SHAPES, true)) {
            $classes[] = 'sf-cards--'.$site['card_shape'];
        }
        if (in_array($site['heading_line'] ?? null, self::HEADING_LINES, true)) {
            $classes[] = 'sf-heads--'.$site['heading_line'];
        }

        return ['classes' => $classes, 'vars' => $vars, 'fonts' => $fonts];
    }

    private function hex(mixed $value, string $path, string $label, bool $required = false): ?string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';
        if ($value === '' && ! $required) {
            return null;
        }
        if (! preg_match(self::HEX, $value)) {
            $this->errors[$path] = $label.' must be a colour like #1a2b3c.';

            return null;
        }

        return $value;
    }

    private function int(mixed $value, int $min, int $max, string $path, string $label): ?int
    {
        if (! is_numeric($value)) {
            $this->errors[$path] = $label.' must be a number.';

            return null;
        }
        $number = (int) round((float) $value);
        if ($number < $min || $number > $max) {
            $this->errors[$path] = $label.' must be between '.$min.' and '.$max.'.';

            return null;
        }

        return $number;
    }

    private static function rgba(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, '#');

        return 'rgba('.hexdec(substr($hex, 0, 2)).','.hexdec(substr($hex, 2, 2)).','.hexdec(substr($hex, 4, 2)).','.self::number($alpha).')';
    }

    private static function number(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') ?: '0';
    }
}
