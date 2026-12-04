<?php

declare(strict_types=1);

namespace App\Site;

use App\Site\Sections\Field;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionValidator;
use Illuminate\Validation\ValidationException;

/**
 * Turns editor input into a stored theme document:
 *
 *   {template_key, template_version, accent_token,
 *    sections: {announcement, header, footer}, menus: {header: MenuItem[], footer: MenuItem[]},
 *    seo: {title, description}}
 *
 * Global sections go through SectionValidator::global(); menu items get the same link rules as
 * link fields. Errors are keyed by path, e.g. "sections.header.settings.brand" or
 * "menus.header.2.label".
 */
final class ThemeValidator
{
    public const GLOBALS = ['announcement', 'header', 'footer'];
    public const MAX_MENU_ITEMS = 40;
    public const MAX_LABEL = 60;
    public const MAX_SEO_TITLE = 70;
    public const MAX_SEO_DESCRIPTION = 160;

    private const ID = '/^[a-z0-9_-]{4,32}$/';
    /** Same allowlist as SectionValidator's link fields. */
    private const URL = '#^(/[^\s]*|https?://[^\s]+|mailto:[^\s]+|tel:[+0-9 ()-]+|\#[a-z0-9_-]+)$#i';

    /** @var array<string, string> */
    private array $errors = [];

    private string $siteKind = '';

    public function __construct(
        private readonly SectionValidator $sections,
        private readonly Registry $registry,
        private readonly TemplateRegistry $templates,
    ) {}

    /**
     * @param  list<int>  $pageIds  pages that page links may point to
     *
     * @throws ValidationException
     */
    public function validate(mixed $input, string $kind, array $pageIds = []): array
    {
        $this->errors = [];
        $this->siteKind = $kind;
        if (! is_array($input)) {
            throw ValidationException::withMessages(['theme' => 'The site settings are not in the expected shape.']);
        }

        $template = $this->templates->get(is_string($input['template_key'] ?? null) ? $input['template_key'] : '', $kind);
        if (! $template) {
            $this->errors['template_key'] = 'Choose a template for this kind of site.';
        }
        $accent = is_string($input['accent_token'] ?? null) ? $input['accent_token'] : 'template';
        if ($accent !== 'template' && ! array_key_exists($accent, TemplateRegistry::ACCENTS)) {
            $this->errors['accent_token'] = 'Choose one of the accent colours shown.';
            $accent = 'template';
        }

        $sections = is_array($input['sections'] ?? null) ? $input['sections'] : [];
        $normalSections = [];
        foreach (self::GLOBALS as $key) {
            try {
                $section = $this->sections->global($key, $sections[$key] ?? $this->registry->make($key, $key), $kind, $pageIds);
                $section['id'] = $key;
                $normalSections[$key] = $section;
            } catch (ValidationException $failure) {
                foreach ($failure->errors() as $path => $messages) {
                    $this->errors['sections.'.$path] = (string) ($messages[0] ?? 'Check this setting.');
                }
            }
        }

        $menus = is_array($input['menus'] ?? null) ? $input['menus'] : [];
        $normalMenus = [
            'header' => $this->menu($menus['header'] ?? [], 'menus.header', $pageIds, allowChildren: true),
            'footer' => $this->menu($menus['footer'] ?? [], 'menus.footer', $pageIds, allowChildren: false),
        ];

        $seo = is_array($input['seo'] ?? null) ? $input['seo'] : [];
        $normalSeo = [
            'title' => $this->plain($seo['title'] ?? '', self::MAX_SEO_TITLE, 'seo.title', 'The site title for search engines'),
            'description' => $this->plain($seo['description'] ?? '', self::MAX_SEO_DESCRIPTION, 'seo.description', 'The site description for search engines'),
        ];

        // Site style: colours, fonts, sizes and button shape for the whole site (STYLE.md §4).
        [$siteStyle, $styleErrors] = (new \App\Site\Sections\SectionStyle)->validateSite($input['style'] ?? null);
        foreach ($styleErrors as $key => $message) {
            $this->errors['style.'.$key] = $message;
        }

        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }

        return [
            'template_key' => $template['key'],
            'template_version' => $template['version'],
            'accent_token' => $accent,
            'sections' => $normalSections,
            'menus' => $normalMenus,
            'seo' => $normalSeo,
        ] + ($siteStyle !== [] ? ['style' => $siteStyle] : []);
    }

    /** @return list<array{id: string, label: string, link: array, children: list<array>}> */
    private function menu(mixed $items, string $path, array $pageIds, bool $allowChildren): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            $this->errors[$path] = 'This menu is not in the expected shape.';

            return [];
        }
        $out = [];
        $count = 0;
        $seen = [];
        foreach ($items as $i => $item) {
            $count++;
            $normal = $this->menuItem($item, "$path.$i", $pageIds, $seen);
            $children = is_array($item) && is_array($item['children'] ?? null) ? $item['children'] : [];
            if ($children !== [] && ! $allowChildren) {
                $this->errors["$path.$i.children"] = 'Footer menu items cannot have sub-items.';
                $children = [];
            }
            if (! array_is_list($children)) {
                $this->errors["$path.$i.children"] = 'These sub-items are not in the expected shape.';
                $children = [];
            }
            foreach ($children as $j => $child) {
                $count++;
                if (is_array($child) && is_array($child['children'] ?? null) && $child['children'] !== []) {
                    $this->errors["$path.$i.children.$j.children"] = 'Menus go two levels deep at most.';
                }
                $normal['children'][] = $this->menuItem($child, "$path.$i.children.$j", $pageIds, $seen);
            }
            $out[] = $normal;
        }
        if ($count > self::MAX_MENU_ITEMS) {
            $this->errors[$path] = 'A menu can hold up to '.self::MAX_MENU_ITEMS.' items.';
        }

        return $out;
    }

    private function menuItem(mixed $item, string $path, array $pageIds, array &$seen): array
    {
        if (! is_array($item)) {
            $this->errors[$path] = 'This menu item is not in the expected shape.';
            $item = [];
        }
        $id = is_string($item['id'] ?? null) && preg_match(self::ID, $item['id']) && ! isset($seen[$item['id']])
            ? $item['id'] : 'm'.bin2hex(random_bytes(5));
        $seen[$id] = true;
        $label = is_scalar($item['label'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $item['label'])) : '';
        if ($label === '') {
            $this->errors["$path.label"] = 'Write a label for this menu item.';
        } elseif (mb_strlen($label) > self::MAX_LABEL) {
            $this->errors["$path.label"] = 'Keep menu labels to '.self::MAX_LABEL.' characters.';
            $label = mb_substr($label, 0, self::MAX_LABEL);
        }

        return ['id' => $id, 'label' => $label, 'link' => $this->link($item['link'] ?? null, "$path.link", $pageIds), 'children' => []];
    }

    /** Same rules as SectionValidator's link fields. */
    private function link(mixed $value, string $path, array $pageIds): array
    {
        $none = ['kind' => 'none', 'page' => null, 'url' => null];
        if (! is_array($value)) {
            return $none;
        }
        $kind = $value['kind'] ?? 'none';
        if ($kind === 'page') {
            $id = is_numeric($value['page'] ?? null) ? (int) $value['page'] : 0;
            if ($pageIds !== [] && ! in_array($id, $pageIds, true)) {
                $this->errors[$path] = 'Choose a page that exists on this site.';

                return $none;
            }

            return ['kind' => 'page', 'page' => $id, 'url' => null];
        }
        if ($kind === 'url') {
            $url = is_string($value['url'] ?? null) ? trim($value['url']) : '';
            if ($url === '') {
                return $none;
            }
            if (mb_strlen($url) > 500 || ! preg_match(self::URL, $url)) {
                $this->errors[$path] = 'Use a web address starting with https://, a path starting with /, mailto: or tel:.';

                return $none;
            }

            return ['kind' => 'url', 'page' => null, 'url' => $url];
        }
        if (in_array($kind, Field::CATALOGUE_LINK_KINDS, true)) {
            // Category, collection or product (stores): the same rules as link fields.
            [$link, $error] = SectionValidator::catalogueLink($value, $this->siteKind);
            if ($error !== null) {
                $this->errors[$path] = $error;
            }

            return $link ?? $none;
        }

        return $none;
    }

    private function plain(mixed $value, int $max, string $path, string $label): string
    {
        $text = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
        if (mb_strlen($text) > $max) {
            $this->errors[$path] = $label.' can be up to '.$max.' characters.';
            $text = mb_substr($text, 0, $max);
        }

        return $text;
    }
}
