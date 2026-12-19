<?php

declare(strict_types=1);

namespace App\Site;

/**
 * Fonts an owner can pick for a section or the whole site (design/notes/STYLE.md §3): Google
 * Fonts families, each with a CSS stack and its css2 family query. Keys are stored in style
 * documents; anything else is rejected by the validators.
 */
final class Fonts
{
    /** key => [name, category, CSS stack, css2 family query] */
    public const CATALOG = [
        'inter' => ['Inter', 'sans', '"Inter", system-ui, sans-serif', 'Inter:wght@300;400;500;600;700;800'],
        'instrument-sans' => ['Instrument Sans', 'sans', '"Instrument Sans", system-ui, sans-serif', 'Instrument+Sans:wght@400;500;600;700'],
        'ibm-plex-sans' => ['IBM Plex Sans', 'sans', '"IBM Plex Sans", system-ui, sans-serif', 'IBM+Plex+Sans:wght@300;400;500;600;700'],
        'poppins' => ['Poppins', 'sans', '"Poppins", system-ui, sans-serif', 'Poppins:wght@300;400;500;600;700;800'],
        'montserrat' => ['Montserrat', 'sans', '"Montserrat", system-ui, sans-serif', 'Montserrat:wght@300;400;500;600;700;800'],
        'dm-sans' => ['DM Sans', 'sans', '"DM Sans", system-ui, sans-serif', 'DM+Sans:wght@300;400;500;600;700;800'],
        'work-sans' => ['Work Sans', 'sans', '"Work Sans", system-ui, sans-serif', 'Work+Sans:wght@300;400;500;600;700;800'],
        'nunito' => ['Nunito', 'sans', '"Nunito", system-ui, sans-serif', 'Nunito:wght@300;400;500;600;700;800'],
        'raleway' => ['Raleway', 'sans', '"Raleway", system-ui, sans-serif', 'Raleway:wght@300;400;500;600;700;800'],
        'space-grotesk' => ['Space Grotesk', 'sans', '"Space Grotesk", system-ui, sans-serif', 'Space+Grotesk:wght@300;400;500;600;700'],
        'rubik' => ['Rubik', 'sans', '"Rubik", system-ui, sans-serif', 'Rubik:wght@300;400;500;600;700;800'],
        'fraunces' => ['Fraunces', 'serif', '"Fraunces", Georgia, serif', 'Fraunces:wght@300;400;500;600;700;800'],
        'playfair-display' => ['Playfair Display', 'serif', '"Playfair Display", Georgia, serif', 'Playfair+Display:wght@400;500;600;700;800'],
        'lora' => ['Lora', 'serif', '"Lora", Georgia, serif', 'Lora:wght@400;500;600;700'],
        'cinzel' => ['Cinzel', 'serif', '"Cinzel", Georgia, serif', 'Cinzel:wght@400;500;600;700'],
        'merriweather' => ['Merriweather', 'serif', '"Merriweather", Georgia, serif', 'Merriweather:wght@300;400;700;900'],
        'cormorant-garamond' => ['Cormorant Garamond', 'serif', '"Cormorant Garamond", Georgia, serif', 'Cormorant+Garamond:wght@300;400;500;600;700'],
        'libre-baskerville' => ['Libre Baskerville', 'serif', '"Libre Baskerville", Georgia, serif', 'Libre+Baskerville:wght@400;700'],
        'source-serif-4' => ['Source Serif 4', 'serif', '"Source Serif 4", Georgia, serif', 'Source+Serif+4:wght@300;400;500;600;700'],
        'instrument-serif' => ['Instrument Serif', 'serif', '"Instrument Serif", Georgia, serif', 'Instrument+Serif'],
        'dm-serif-display' => ['DM Serif Display', 'display', '"DM Serif Display", Georgia, serif', 'DM+Serif+Display'],
        'oswald' => ['Oswald', 'display', '"Oswald", Impact, sans-serif', 'Oswald:wght@300;400;500;600;700'],
        'bebas-neue' => ['Bebas Neue', 'display', '"Bebas Neue", Impact, sans-serif', 'Bebas+Neue'],
        'abril-fatface' => ['Abril Fatface', 'display', '"Abril Fatface", Georgia, serif', 'Abril+Fatface'],
        'great-vibes' => ['Great Vibes', 'script', '"Great Vibes", cursive', 'Great+Vibes'],
        'dancing-script' => ['Dancing Script', 'script', '"Dancing Script", cursive', 'Dancing+Script:wght@400;500;600;700'],
        'mukta' => ['Mukta (Hindi)', 'devanagari', '"Mukta", system-ui, sans-serif', 'Mukta:wght@300;400;500;600;700;800'],
        'hind' => ['Hind (Hindi)', 'devanagari', '"Hind", system-ui, sans-serif', 'Hind:wght@300;400;500;600;700'],
        'tiro-devanagari-hindi' => ['Tiro Devanagari Hindi', 'devanagari', '"Tiro Devanagari Hindi", Georgia, serif', 'Tiro+Devanagari+Hindi'],
        'noto-serif-devanagari' => ['Noto Serif Devanagari', 'devanagari', '"Noto Serif Devanagari", Georgia, serif', 'Noto+Serif+Devanagari:wght@400;500;600;700'],
    ];

    public const CATEGORIES = ['sans' => 'Sans-serif', 'serif' => 'Serif', 'display' => 'Display', 'script' => 'Handwriting', 'devanagari' => 'Hindi (Devanagari)'];

    public static function exists(mixed $key): bool
    {
        return is_string($key) && isset(self::CATALOG[$key]);
    }

    /** The family comes in a single weight (its css2 query asks for none). */
    public static function oneWeight(mixed $key): bool
    {
        return self::exists($key) && ! str_contains(self::CATALOG[$key][3], ':wght@');
    }

    /** The font has capitals only, so whole paragraphs are not set in it. */
    public static function capitalsOnly(mixed $key): bool
    {
        return in_array($key, ['bebas-neue', 'cinzel'], true);
    }

    /** Headings in this font keep normal letter spacing instead of a template's tight one. */
    public static function needsRoom(mixed $key): bool
    {
        return self::exists($key) && (in_array($key, ['abril-fatface', 'bebas-neue'], true) || in_array(self::CATALOG[$key][1], ['script', 'devanagari'], true));
    }

    public static function stack(string $key): ?string
    {
        return self::CATALOG[$key][2] ?? null;
    }

    /** One css2 URL for the given font keys (unknown keys ignored), or null when there are none. */
    public static function url(array $keys): ?string
    {
        $families = [];
        foreach (array_unique(array_filter($keys, 'is_string')) as $key) {
            if (isset(self::CATALOG[$key])) {
                $families[] = 'family='.self::CATALOG[$key][3];
            }
        }
        sort($families);

        return $families === [] ? null : 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
    }

    /** For the editor: [{key, name, category, category_name, stack, url}]. */
    public static function forEditor(): array
    {
        $out = [];
        foreach (self::CATALOG as $key => [$name, $category, $stack]) {
            $out[] = [
                'key' => $key, 'name' => $name, 'category' => $category, 'category_name' => self::CATEGORIES[$category],
                'stack' => $stack, 'url' => self::url([$key]),
            ];
        }

        return $out;
    }
}
