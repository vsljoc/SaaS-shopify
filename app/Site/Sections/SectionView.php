<?php

declare(strict_types=1);

namespace App\Site\Sections;

/**
 * Small presentation helpers shared by the section views in resources/views/sites/sections.
 * Nothing here queries data or writes anything; it only turns stored settings into markup choices.
 */
final class SectionView
{
    private const TEMPLATES = [
        'ecommerce-modern-store' => 'modern',
        'ecommerce-editorial-boutique' => 'editorial',
        'dynamic-business-professional' => 'business',
        'dynamic-creative-portfolio' => 'creative',
    ];

    /** Short name of the template in use: modern, editorial, business or creative. */
    public static function tpl(RenderContext $ctx): string
    {
        return self::TEMPLATES[$ctx->template['style'] ?? $ctx->template['key'] ?? ''] ?? 'modern';
    }

    /** The first section's heading is the page title (h1); every later heading is an h2. */
    public static function headingTag(?int $index): string
    {
        return $index === 0 ? 'h1' : 'h2';
    }

    /** The section root id: the owner's anchor name when set, otherwise the section id. */
    public static function anchor(array $section, array $settings): string
    {
        $anchor = strtolower(trim((string) ($settings['anchor'] ?? '')));
        $anchor = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', $anchor), '-');
        if ($anchor !== '') {
            return $anchor;
        }
        $id = (string) ($section['id'] ?? '');

        return preg_match('/^[a-z0-9_-]{1,40}$/', $id) ? $id : 'section';
    }

    /** Section background class for a colour field ("" keeps the template's own background). */
    public static function background(?string $color, string $templateDefault = ''): string
    {
        $color = (string) $color;
        if ($color === '') {
            $color = $templateDefault;
        }

        return match ($color) {
            'accent' => 'sf-section--accent',
            'ink' => 'sf-section--ink',
            'surface' => 'sf-section--surface',
            'canvas' => 'sf-section--canvas',
            default => '',
        };
    }

    /**
     * Splits sanitised rich text into its opening paragraph and the rest, so templates can set the
     * first paragraph as a lede. Returns ['', $html] when the text does not open with a paragraph.
     *
     * @return array{0: string, 1: string} [inner HTML of the first paragraph, remaining HTML]
     */
    public static function lede(string $html): array
    {
        $html = trim($html);
        if (preg_match('#^<p>(.*?)</p>(.*)$#s', $html, $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return ['', $html];
    }

    /** Sanitised rich text has visible words. */
    public static function hasText(?string $html): bool
    {
        return trim(html_entity_decode(strip_tags((string) $html))) !== '';
    }

    public static function email(?string $email): ?string
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** tel: target for a typed phone number, or null when it has too few digits to dial. */
    public static function tel(?string $phone): ?string
    {
        $digits = (string) preg_replace('/[^0-9+]/', '', (string) $phone);

        return strlen(ltrim($digits, '+')) >= 6 ? 'tel:'.$digits : null;
    }

    /** The site name shown in the header (falls back to the site's own name). */
    public static function brand(RenderContext $ctx): string
    {
        $brand = trim((string) ($ctx->theme['sections']['header']['settings']['brand'] ?? ''));

        return $brand !== '' ? $brand : (string) ($ctx->site->store_name ?? '');
    }

    /** First letter for picture placeholders. */
    public static function initial(?string $text): string
    {
        $text = trim((string) $text);

        return $text === '' ? '' : mb_strtoupper(mb_substr($text, 0, 1));
    }

    /** Card cue character for the "card icon" setting. */
    public static function cue(?string $icon): ?string
    {
        return ['arrow' => '→', 'plus' => '+'][(string) $icon] ?? null;
    }

    /**
     * A menu from the theme with its links resolved: items whose link points nowhere and that have
     * no children are dropped. `current` marks the page being shown.
     *
     * @return list<array{label: string, href: ?string, current: bool, children: list<array{label: string, href: string, current: bool}>}>
     */
    public static function menu(RenderContext $ctx, string $which, ?string $currentUrl = null): array
    {
        $items = $ctx->theme['menus'][$which] ?? [];
        if (! is_array($items)) {
            return [];
        }
        $current = $currentUrl !== null ? rtrim($currentUrl, '/') : null;
        $isCurrent = static fn (?string $href): bool => $href !== null && $current !== null && rtrim($href, '/') === $current;
        $out = [];
        foreach (array_slice($items, 0, 40) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $children = [];
            if ($which === 'header') {
                foreach (is_array($item['children'] ?? null) ? $item['children'] : [] as $child) {
                    $childLabel = is_array($child) ? trim((string) ($child['label'] ?? '')) : '';
                    $childHref = is_array($child) ? $ctx->href($child['link'] ?? null) : null;
                    if ($childLabel !== '' && $childHref !== null) {
                        $children[] = ['label' => $childLabel, 'href' => $childHref, 'current' => $isCurrent($childHref)];
                    }
                }
            }
            $href = $ctx->href($item['link'] ?? null);
            if ($href === null && $children === []) {
                continue;
            }
            $out[] = [
                'label' => $label,
                'href' => $href,
                'current' => $isCurrent($href) || in_array(true, array_column($children, 'current'), true),
                'children' => $children,
            ];
        }

        return $out;
    }

    /**
     * YouTube or Vimeo address → ids and the privacy-friendly embed URL; null for any other host.
     *
     * @return array{provider: string, label: string, id: string, embed: string, watch: string}|null
     */
    public static function video(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || mb_strlen($url) > 300) {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = (string) preg_replace('/^(www\.|m\.)/', '', $host);
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $youtube = null;
        if ($host === 'youtu.be') {
            $youtube = explode('/', trim($path, '/'))[0] ?? null;
        } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
            if ($path === '/watch') {
                $youtube = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (preg_match('#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m)) {
                $youtube = $m[2];
            }
        }
        if ($youtube !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $youtube)) {
            return [
                'provider' => 'youtube', 'label' => 'YouTube', 'id' => $youtube,
                'embed' => 'https://www.youtube-nocookie.com/embed/'.$youtube.'?autoplay=1&rel=0',
                'watch' => 'https://www.youtube.com/watch?v='.$youtube,
            ];
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(\d{6,12})(?:/|$)#', $path.'/', $m)) {
            return [
                'provider' => 'vimeo', 'label' => 'Vimeo', 'id' => $m[1],
                'embed' => 'https://player.vimeo.com/video/'.$m[1].'?autoplay=1&dnt=1',
                'watch' => 'https://vimeo.com/'.$m[1],
            ];
        }

        return null;
    }
}
