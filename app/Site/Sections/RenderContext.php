<?php

declare(strict_types=1);

namespace App\Site\Sections;

use App\Models\Tenant;

/**
 * Everything a section view needs besides its own settings: the site, its template and theme,
 * how to turn stored image and link values into URLs, and whether the page is being edited.
 */
final class RenderContext
{
    /**
     * @param array $template  TemplateRegistry manifest (key, theme, fonts, …)
     * @param array $theme     the theme document in use (draft in previews, published otherwise)
     * @param array<int, string> $pageSlugs  page id => slug ('' is the home page)
     * @param array<int, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}> $media  media id => resolved image
     */
    public function __construct(
        public readonly Tenant $site,
        public readonly array $template,
        public readonly array $theme = [],
        public readonly bool $editing = false,
        public readonly bool $preview = false,
        public readonly bool $demo = false,
        private readonly array $pageSlugs = [],
        private array $media = [],
        public readonly array $query = [],
        private readonly string $baseUrl = '',
    ) {}

    public function kind(): string
    {
        return (string) $this->site->site_type;
    }

    public function isStore(): bool
    {
        return $this->kind() === SectionType::KIND_STORE;
    }

    /** @param array<int, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}> $media */
    public function withMedia(array $media): self
    {
        $clone = clone $this;
        $clone->media = $media + $this->media;

        return $clone;
    }

    /** Resolved image for an image field value (media id or "demo:name"), or null. */
    public function image(mixed $value): ?array
    {
        if (is_string($value) && preg_match('/^demo:([a-z0-9-]{1,60})$/', $value, $m)) {
            $url = global_asset('images/demo/'.$m[1].'.svg');

            return ['url' => $url, 'srcset' => '', 'alt' => '', 'width' => 800, 'height' => 800];
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return $this->media[(int) $value] ?? null;
        }

        return null;
    }

    /** href for a link field value, or null when it points nowhere. */
    public function href(mixed $link): ?string
    {
        if (! is_array($link)) {
            return null;
        }

        return match ($link['kind'] ?? 'none') {
            'page' => array_key_exists((int) ($link['page'] ?? 0), $this->pageSlugs)
                ? $this->baseUrl.'/'.ltrim($this->pageSlugs[(int) $link['page']], '/')
                : null,
            'url' => is_string($link['url'] ?? null) && $link['url'] !== '' ? $link['url'] : null,
            default => null,
        };
    }

    /** URL of a page by slug on this site (respects previews and demos, which have no real host). */
    public function pageUrl(string $slug = ''): string
    {
        return $this->baseUrl.'/'.ltrim($slug, '/');
    }

    /**
     * Attribute that marks an element as editable in place: data-field="headline" or, inside a
     * repeatable block, data-field="blocks.2.question". Empty outside the editor.
     */
    public function edit(string $field, ?int $block = null): string
    {
        if (! $this->editing) {
            return '';
        }
        $path = $block === null ? $field : 'blocks.'.$block.'.'.$field;

        return ' data-field="'.e($path).'"';
    }
}
