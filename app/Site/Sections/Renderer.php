<?php

declare(strict_types=1);

namespace App\Site\Sections;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Draws a list of stored sections with their Blade views. Unknown or broken sections are skipped
 * (and marked in the editor) so one bad section never blanks a page.
 */
final class Renderer
{
    public function __construct(private readonly Registry $registry, private readonly ?MediaLookup $media = null) {}

    /** @param list<array> $sections */
    public function render(array $sections, RenderContext $context): string
    {
        $context = $this->withMedia($sections, $context);
        $html = '';
        foreach ($sections as $index => $section) {
            $html .= $this->section($section, $context, $index);
        }

        return $html;
    }

    /** A global section (announcement, header, footer) from the theme document. */
    public function global(string $key, array $section, RenderContext $context): string
    {
        $context = $this->withMedia([$section], $context);

        return $this->section(['type' => $key, 'id' => $key] + $section, $context, null);
    }

    private function section(array $section, RenderContext $context, ?int $index): string
    {
        $type = $this->registry->get((string) ($section['type'] ?? ''));
        if (! $type) {
            return $context->editing ? $this->missing($section) : '';
        }
        if (($section['hidden'] ?? false) && ! $context->editing) {
            return '';
        }
        $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
        foreach ($type->fields() as $field) {
            $settings[$field->key] ??= $field->defaultValue();
        }
        $blocks = is_array($section['blocks'] ?? null) ? $section['blocks'] : [];

        try {
            $data = $type->data($settings, $blocks, $context);
            if ($data === null) {
                return $context->editing ? $this->empty($section, $type) : '';
            }
            $html = view('sites.sections.'.$type->key(), [
                'section' => $section,
                'settings' => $settings,
                'blocks' => $blocks,
                'data' => $data,
                'ctx' => $context,
                'index' => $index,
            ])->render();
        } catch (Throwable $failure) {
            Log::warning('Section failed to render', ['type' => $type->key(), 'exception_type' => $failure::class, 'message' => $failure->getMessage()]);
            if (app()->hasDebugModeEnabled() && ! $context->editing) {
                throw $failure;
            }

            return $context->editing ? $this->missing($section) : '';
        }

        $html = $this->styled($section, $type, $html, $context);
        if (! $context->editing) {
            return $html;
        }

        return '<div class="ed-section'.(($section['hidden'] ?? false) ? ' is-hidden' : '').'" data-section-id="'.e((string) ($section['id'] ?? '')).'" data-section-type="'.e($type->key()).'" data-section-name="'.e($type->name()).'">'.$html.'</div>';
    }

    /**
     * Wraps the section in its style box (design/notes/STYLE.md §2). Unstyled sections are wrapped
     * only in the editor, so the frame can restyle them live. Fonts used are remembered for the
     * page's font link (usedFonts()).
     */
    private function styled(array $section, SectionType $type, string $html, RenderContext $context): string
    {
        $style = is_array($section['style'] ?? null) ? $section['style'] : [];
        if ($style === [] && ! $context->editing) {
            return $html;
        }
        $attributes = SectionStyle::attributes($style, $context->image(...));
        foreach ($attributes['fonts'] as $font) {
            self::$fonts[$font] = true;
        }
        $classes = ['sf-sx', ...($type->key() === 'header' ? ['sf-sx--contents'] : []), ...$attributes['classes']];
        $inline = SectionStyle::inline($attributes['vars']);

        return '<div class="'.e(implode(' ', $classes)).'"'.($inline !== '' ? ' style="'.e($inline).'"' : '').'>'.$html.'</div>';
    }

    /** @var array<string, true> fonts used by the sections rendered in this request */
    private static array $fonts = [];

    /** A section view needs this font on the page (e.g. a handwritten signature line). */
    public static function useFont(string $key): void
    {
        if (\App\Site\Fonts::exists($key)) {
            self::$fonts[$key] = true;
        }
    }

    /** Font keys the sections rendered so far use (for the page's Google Fonts link). @return list<string> */
    public static function usedFonts(): array
    {
        return array_keys(self::$fonts);
    }

    private function withMedia(array $sections, RenderContext $context): RenderContext
    {
        if (! $this->media) {
            return $context;
        }
        $ids = [];
        foreach ($sections as $section) {
            $type = $this->registry->get((string) ($section['type'] ?? ''));
            if (! $type) {
                continue;
            }
            $this->collectImages($type->fields(), $section['settings'] ?? [], $ids);
            $styleImage = $section['style']['background']['image'] ?? null;
            if (is_int($styleImage) && $styleImage > 0) {
                $ids[$styleImage] = true;
            }
            $definitions = $type->blocks();
            foreach (is_array($section['blocks'] ?? null) ? $section['blocks'] : [] as $block) {
                $definition = $definitions[$block['type'] ?? ''] ?? null;
                if ($definition) {
                    $this->collectImages($definition['fields'], $block['settings'] ?? [], $ids);
                }
            }
        }

        return $ids === [] ? $context : $context->withMedia($this->media->resolve(array_keys($ids)));
    }

    /** @param list<Field> $fields */
    private function collectImages(array $fields, mixed $settings, array &$ids): void
    {
        if (! is_array($settings)) {
            return;
        }
        foreach ($fields as $field) {
            $value = $settings[$field->key] ?? null;
            if ($field->type === 'image' && is_int($value) && $value > 0) {
                $ids[$value] = true;
            }
        }
    }

    private function missing(array $section): string
    {
        return '<div class="ed-section ed-section--broken" data-section-id="'.e((string) ($section['id'] ?? '')).'"><p>This section could not be shown. Remove it or choose another.</p></div>';
    }

    private function empty(array $section, SectionType $type): string
    {
        return '<div class="ed-section ed-section--empty" data-section-id="'.e((string) ($section['id'] ?? '')).'" data-section-type="'.e($type->key()).'" data-section-name="'.e($type->name()).'"><p>'.e($type->name()).' has nothing to show yet. Visitors will not see it.'.(in_array($type->key(), ['featured-products', 'product-tabs', 'category-tiles', 'collection-row'], true) ? ' Add and publish products (and categories or collections) under Store in the site admin, and they appear here.' : '').($type->key() === 'booking' ? ' Choose booking pages under Booking &amp; chat in the site admin, and their meeting types appear here.' : '').'</p></div>';
    }
}
