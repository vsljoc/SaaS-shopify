<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Small presentation helpers for the tenant site templates. Everything here works on content the
 * owner already stores (about text, descriptions, project bodies, image paths); nothing is persisted.
 */
final class SiteContent
{
    /** Length bands for the hero headline; templates size their h1 by band (data-len). */
    private const HEADLINE_BANDS = ['short' => 24, 'medium' => 36, 'long' => 48];

    /**
     * Splits free text at blank lines into paragraphs. Single line breaks inside a paragraph are
     * kept (the templates set white-space: pre-line on paragraphs).
     *
     * @return list<string>
     */
    public static function paragraphs(?string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
        if ($text === '') {
            return [];
        }
        $parts = preg_split('/\n[ \t]*\n+/', $text) ?: [$text];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
    }

    /** The first paragraph, shortened for cards. */
    public static function excerpt(?string $text, int $limit = 140): string
    {
        $first = self::paragraphs($text)[0] ?? '';

        return Str::limit(preg_replace('/\s+/', ' ', $first) ?? '', $limit);
    }

    /** short (up to 24 characters), medium (36), long (48) or xlong, so every template keeps a headline to two lines. */
    public static function headlineLength(?string $headline): string
    {
        $length = mb_strlen(trim((string) $headline));
        foreach (self::HEADLINE_BANDS as $band => $max) {
            if ($length <= $max) {
                return $band;
            }
        }

        return 'xlong';
    }

    /**
     * Public URL of a product or project picture. Template demos carry an `image_url` pointing at
     * the bundled art in public/images/demo; real records store a path on the public disk.
     */
    public static function imageUrl(mixed $item): ?string
    {
        $url = data_get($item, 'image_url');
        if (is_string($url) && $url !== '') {
            return $url;
        }
        $path = data_get($item, 'image_path');

        return is_string($path) && $path !== '' ? global_asset('storage/'.$path) : null;
    }

    /** Hero picture URL from the content array (demo art or an uploaded file). */
    public static function heroUrl(array $content): ?string
    {
        if (filled($content['hero_image_url'] ?? null)) {
            return (string) $content['hero_image_url'];
        }

        return filled($content['hero_image_path'] ?? null) ? global_asset('storage/'.$content['hero_image_path']) : null;
    }

    /**
     * The section order to render: the owner's order when it is a permutation of the template's
     * blocks, otherwise the template default. Accepts the stored array or a comma list.
     *
     * @return list<string>
     */
    public static function blockOrder(array $content, array $template): array
    {
        $blocks = $template['blocks'] ?? [];
        $order = $content['block_order'] ?? null;
        if (is_string($order)) {
            $order = array_filter(explode(',', $order));
        }
        if (! is_array($order)) {
            return $blocks;
        }
        $order = array_values(array_map('strval', $order));
        $a = $order;
        $b = $blocks;
        sort($a);
        sort($b);

        return $a === $b ? $order : $blocks;
    }
}
