<?php

declare(strict_types=1);

namespace App\Site;

use App\Site\Sections\Field;
use App\Site\Sections\Registry;

/**
 * Visits the typed fields of stored sections using the section library: which settings are
 * pictures (media ids) and which are links. Used to check media references, to find where a
 * picture is used and to turn preset page references ("page": "about") into page ids.
 */
final class SectionWalker
{
    public function __construct(private readonly Registry $registry) {}

    /**
     * Media ids used by image fields, keyed by the field's path ("sections.2.settings.image").
     *
     * @param  list<array>  $sections
     * @return array<string, int>
     */
    public function mediaIds(array $sections, string $prefix = 'sections'): array
    {
        $found = [];
        foreach ($sections as $i => $section) {
            $this->visit($section, "$prefix.$i", function (Field $field, mixed $value, string $path) use (&$found): mixed {
                if ($field->type === 'image' && (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value > 0) {
                    $found[$path] = (int) $value;
                }

                return $value;
            });
        }

        return $found;
    }

    /** Media ids used by the theme's global sections. @return array<string, int> */
    public function themeMediaIds(array $theme): array
    {
        $found = [];
        foreach (is_array($theme['sections'] ?? null) ? $theme['sections'] : [] as $key => $section) {
            if (is_array($section)) {
                $found += $this->mediaIds([['type' => $key] + $section], 'sections.'.$key);
            }
        }

        return $found;
    }

    /**
     * Rewrites every link and image value of the given sections with $map(Field, value).
     *
     * @param  list<array>  $sections
     * @return list<array>
     */
    public function mapValues(array $sections, callable $map): array
    {
        foreach ($sections as $i => $section) {
            $sections[$i] = $this->visit($section, (string) $i, static fn (Field $field, mixed $value): mixed => $map($field, $value));
        }

        return $sections;
    }

    /**
     * Rewrites every value of the given field types (e.g. the catalogue pickers) with $map(Field, value).
     *
     * @param  list<array>  $sections
     * @param  list<string>  $types
     * @return list<array>
     */
    public function mapFields(array $sections, array $types, callable $map): array
    {
        foreach ($sections as $i => $section) {
            $sections[$i] = $this->visit($section, (string) $i, static fn (Field $field, mixed $value): mixed => $map($field, $value), $types);
        }

        return $sections;
    }

    /** @param list<string> $types */
    private function visit(mixed $section, string $path, callable $callback, array $types = ['image', 'link']): mixed
    {
        if (! is_array($section)) {
            return $section;
        }
        $type = $this->registry->get((string) ($section['type'] ?? ''));
        if (! $type) {
            return $section;
        }
        if (is_array($section['settings'] ?? null)) {
            $section['settings'] = $this->fields($type->fields(), $section['settings'], "$path.settings", $callback, $types);
        }
        // The style's background picture (design/notes/STYLE.md §1) counts as an image field; when
        // the callback drops it, the background goes too.
        if (in_array('image', $types, true) && array_key_exists('image', $section['style']['background'] ?? [])) {
            $value = $callback(Field::image('style_background', 'Background picture'), $section['style']['background']['image'], "$path.style.background.image");
            if ($value === null) {
                unset($section['style']['background']);
                if ($section['style'] === []) {
                    unset($section['style']);
                }
            } else {
                $section['style']['background']['image'] = $value;
            }
        }
        $definitions = $type->blocks();
        if ($definitions !== [] && is_array($section['blocks'] ?? null)) {
            foreach ($section['blocks'] as $j => $block) {
                $definition = is_array($block) ? ($definitions[$block['type'] ?? ''] ?? null) : null;
                if ($definition && is_array($block['settings'] ?? null)) {
                    $section['blocks'][$j]['settings'] = $this->fields($definition['fields'], $block['settings'], "$path.blocks.$j.settings", $callback, $types);
                }
            }
        }

        return $section;
    }

    /**
     * @param  list<Field>  $fields
     * @param  list<string>  $types
     */
    private function fields(array $fields, array $settings, string $path, callable $callback, array $types = ['image', 'link']): array
    {
        foreach ($fields as $field) {
            if (! in_array($field->type, $types, true) || ! array_key_exists($field->key, $settings)) {
                continue;
            }
            $settings[$field->key] = $callback($field, $settings[$field->key], "$path.{$field->key}");
        }

        return $settings;
    }
}
