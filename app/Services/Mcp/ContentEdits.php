<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Site\Sections\Field;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionType;
use App\Site\ThemeValidator;

/**
 * Small changes to a page or to the design, so an assistant sends only what it changes and leaves the rest as it is.
 * Works on the sections of a site and of a template alike. Values are not checked here: the services that store them
 * do that with the same rules as the editor. Those rules drop a setting they do not know without a word, so names and
 * kinds of links are checked here: an assistant must not believe that something was saved when it was not.
 */
final class ContentEdits
{
    public function __construct(private readonly Registry $registry) {}

    /**
     * @param  list<array>  $sections
     * @param  list<array{action: string, id?: string, type?: string, after?: string, settings?: array, blocks?: array, hidden?: bool, style?: ?array}>  $changes
     * @return array{0: list<array>, 1: list<string>} the new sections and the ids that were added or changed
     */
    public function sections(array $sections, array $changes, string $kind): array
    {
        $touched = [];
        foreach ($changes as $n => $change) {
            $where = 'changes.'.$n.': ';
            if ($change['action'] === 'add') {
                $type = $this->registry->get((string) ($change['type'] ?? ''));
                if (! $type || $type->isGlobal() || ! in_array($kind, $type->kinds(), true)) {
                    throw new ToolProblem($where.'"type" must be one of the section types describe_sections lists for this kind of site.');
                }
                $new = $this->changed($this->registry->make($type->key()), $change, $where);
                array_splice($sections, $this->place($sections, $change['after'] ?? null, $where), 0, [$new]);
                $touched[] = $new['id'];

                continue;
            }
            $at = $this->find($sections, $change['id'] ?? null, $where);
            if ($change['action'] === 'change') {
                $sections[$at] = $this->changed($sections[$at], $change, $where);
                $touched[] = $sections[$at]['id'];
            } else {
                $taken = array_splice($sections, $at, 1);
                if ($change['action'] === 'move') {
                    array_splice($sections, $this->place($sections, $change['after'] ?? null, $where), 0, $taken);
                }
            }
        }

        return [$sections, array_values(array_unique($touched))];
    }

    /**
     * The theme with the given parts changed: header, footer and announcement (their settings), menus, style, accent
     * and text for search engines. A style setting that is sent as null goes back to the template's own.
     */
    public function design(array $theme, array $input): array
    {
        foreach (ThemeValidator::GLOBALS as $key) {
            if (isset($input[$key])) {
                $theme['sections'][$key] = $this->changed($theme['sections'][$key] ?? $this->registry->make($key, $key), $input[$key], $key.': ');
            }
        }
        foreach ($input['menus'] ?? [] as $menu => $items) {
            $this->checkMenu(is_array($items) ? $items : [], 'menus.'.$menu);
        }
        foreach (['menus', 'seo', 'style'] as $part) {
            if (isset($input[$part])) {
                $theme[$part] = array_filter(array_replace(is_array($theme[$part] ?? null) ? $theme[$part] : [], $input[$part]), static fn (mixed $value): bool => $value !== null);
            }
        }

        return array_replace($theme, array_filter(array_intersect_key($input, ['accent_token' => 1, 'template_key' => 1])));
    }

    /** What is on a page, without all settings: enough to find the section to change. @return list<array> */
    public function outline(array $sections): array
    {
        return array_map(function (array $section): array {
            $text = '';
            foreach (['heading', 'title', 'text', 'body', 'label', 'brand'] as $key) {
                if (is_string($section['settings'][$key] ?? null) && trim(strip_tags($section['settings'][$key])) !== '') {
                    $text = mb_strimwidth(trim(strip_tags($section['settings'][$key])), 0, 80, '…');
                    break;
                }
            }

            return array_filter(['id' => $section['id'] ?? null, 'type' => $section['type'] ?? null, 'text' => $text, 'items' => count($section['blocks'] ?? []), 'hidden' => (bool) ($section['hidden'] ?? false)]);
        }, array_values($sections));
    }

    /**
     * Settings are merged, and so is the style (a part sent as null is removed). Items are replaced as a list, but one
     * sent with its id keeps the settings that are not sent.
     */
    private function changed(array $section, array $change, string $where): array
    {
        $this->checkNames($this->registry->get((string) ($section['type'] ?? '')), $change, $where);
        $section['settings'] = array_replace($section['settings'] ?? [], $change['settings'] ?? []);
        if (isset($change['blocks'])) {
            $old = array_column($section['blocks'] ?? [], null, 'id');
            $section['blocks'] = array_map(static function (mixed $block) use ($old): mixed {
                $before = is_array($block) && is_string($block['id'] ?? null) ? ($old[$block['id']] ?? null) : null;

                return $before === null ? $block : ['settings' => array_replace($before['settings'], is_array($block['settings'] ?? null) ? $block['settings'] : [])] + $block + $before;
            }, array_values($change['blocks']));
        }
        if (isset($change['hidden'])) {
            $section['hidden'] = (bool) $change['hidden'];
        }
        if (isset($change['style'])) {
            $section['style'] = array_filter(array_replace($section['style'] ?? [], $change['style']), static fn (mixed $value): bool => $value !== null);
        }

        return $section;
    }

    private function checkNames(?SectionType $type, array $change, string $where): void
    {
        if (! $type) {
            return;
        }
        $this->checkSettings($type->fields(), $change['settings'] ?? [], $where.'settings');
        $kinds = $type->blocks();
        foreach ($change['blocks'] ?? [] as $n => $block) {
            $kind = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : (count($kinds) === 1 ? array_key_first($kinds) : null);
            if ($kind !== null && ! isset($kinds[$kind])) {
                throw new ToolProblem($where.'"'.mb_substr($kind, 0, 60).'" is not a kind of item of "'.$type->key().'". It has: '.(implode(', ', array_keys($kinds)) ?: 'none').'.');
            }
            if ($kind !== null && is_array($block) && is_array($block['settings'] ?? null)) {
                $this->checkSettings($kinds[$kind]['fields'], $block['settings'], $where.'blocks.'.$n.'.settings');
            }
        }
    }

    /** @param list<Field> $fields */
    private function checkSettings(array $fields, array $settings, string $where): void
    {
        $fields = array_column(array_map(static fn (Field $f): array => ['key' => $f->key, 'type' => $f->type], $fields), 'type', 'key');
        foreach ($settings as $name => $value) {
            if (! isset($fields[$name])) {
                throw new ToolProblem($where.': there is no setting "'.mb_substr((string) $name, 0, 60).'". There is: '.implode(', ', array_keys($fields)).'.');
            }
            if ($fields[$name] === 'link' && $value !== null) {
                $this->checkLink($value, $where.'.'.$name);
            }
        }
    }

    private function checkMenu(array $items, string $where): void
    {
        foreach ($items as $n => $item) {
            if (is_array($item)) {
                $this->checkLink($item['link'] ?? null, $where.'.'.$n.'.link');
                $this->checkMenu(is_array($item['children'] ?? null) ? $item['children'] : [], $where.'.'.$n.'.children');
            }
        }
    }

    private function checkLink(mixed $link, string $where): void
    {
        if (! is_array($link) || ! in_array($link['kind'] ?? null, Field::LINK_KINDS, true)) {
            throw new ToolProblem($where.': write a link as {"kind": "page", "page": …} or {"kind": "url", "url": …}; describe_sections shows every kind.');
        }
    }

    private function find(array $sections, ?string $id, string $where): int
    {
        $at = $id === null ? false : array_search($id, array_column($sections, 'id'), true);

        return $at === false ? throw new ToolProblem($where.'there is no section with the id "'.mb_substr((string) $id, 0, 40).'" on this page.') : $at;
    }

    /** Position after the named section, first for "start", last when nothing is said. */
    private function place(array $sections, ?string $after, string $where): int
    {
        return match ($after) {
            null => count($sections),
            'start' => 0,
            default => $this->find($sections, $after, $where) + 1,
        };
    }
}
