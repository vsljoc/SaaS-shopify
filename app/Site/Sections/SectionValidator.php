<?php

declare(strict_types=1);

namespace App\Site\Sections;

use App\Support\RichText;
use Illuminate\Validation\ValidationException;

/**
 * Turns editor input into a stored page document: known section types only, known fields only,
 * every value coerced to its field's shape and limits, rich text sanitised. Anything else is
 * dropped or reported with a path such as "sections.2.settings.headline".
 */
final class SectionValidator
{
    private const MAX_SECTIONS = 60;
    private const ID = '/^[a-z0-9_-]{4,32}$/';
    private const URL = '#^(/[^\s]*|https?://[^\s]+|mailto:[^\s]+|tel:[+0-9 ()-]+|\#[a-z0-9_-]+)$#i';

    /** @var array<string, string> */
    private array $errors = [];

    /** Kind of site being validated (catalogue links and fields exist on stores only). */
    private string $siteKind = '';

    /**
     * Template pictures ("asset:<name>") an image field may hold while a template preset is
     * validated (SitePresets); empty everywhere else, so a site's own saves never accept them.
     *
     * @var array<string, true>
     */
    private static array $assetNames = [];

    public function __construct(private readonly Registry $registry) {}

    /** An image value as stored: media id, "demo:<name>", an allowed "asset:<name>", or null. */
    public static function imageValue(mixed $value): int|string|null
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^demo:[a-z0-9-]{1,60}$/', $value)) {
            return $value;
        }
        if (is_string($value) && str_starts_with($value, 'asset:') && isset(self::$assetNames[substr($value, 6)])) {
            return $value;
        }

        return null;
    }

    /**
     * Runs $callback with image fields accepting "asset:<name>" for the given names.
     *
     * @template T
     * @param  list<string>  $names
     * @param  callable(): T  $callback
     * @return T
     */
    public static function allowingAssets(array $names, callable $callback): mixed
    {
        $previous = self::$assetNames;
        self::$assetNames = array_fill_keys(array_map('strval', $names), true);
        try {
            return $callback();
        } finally {
            self::$assetNames = $previous;
        }
    }

    /**
     * A link into a store's catalogue ({kind: category|collection|product, id}), shared with the
     * theme's menus. Returns [normal link or null, error message or null]. The id is checked for
     * shape only: the editor offers the store's own categories, collections and products, and a
     * link whose target is hidden, a draft or deleted renders as no link (RenderContext::href).
     *
     * @return array{0: ?array, 1: ?string}
     */
    public static function catalogueLink(mixed $value, string $siteKind): array
    {
        $kind = is_array($value) ? ($value['kind'] ?? null) : null;
        if (! in_array($kind, Field::CATALOGUE_LINK_KINDS, true)) {
            return [null, null];
        }
        if ($siteKind !== SectionType::KIND_STORE) {
            return [null, 'Links to categories, collections and products are for online stores.'];
        }
        $id = is_numeric($value['id'] ?? null) ? (int) $value['id'] : 0;
        if ($id <= 0) {
            return [null, ['category' => 'Choose a category to link to.', 'collection' => 'Choose a collection to link to.', 'product' => 'Choose a product to link to.'][$kind]];
        }

        return [['kind' => $kind, 'page' => null, 'url' => null, 'id' => $id], null];
    }

    /**
     * @param  mixed  $sections  list of sections from the editor
     * @param  list<int>  $pageIds  page ids that link fields may point to
     * @return list<array>
     *
     * @throws ValidationException
     */
    public function page(mixed $sections, string $kind, array $pageIds = []): array
    {
        $this->errors = [];
        $this->siteKind = $kind;
        if (! is_array($sections) || ! array_is_list($sections)) {
            throw ValidationException::withMessages(['sections' => 'The page content is not in the expected shape.']);
        }
        if (count($sections) > self::MAX_SECTIONS) {
            throw ValidationException::withMessages(['sections' => 'A page can hold up to '.self::MAX_SECTIONS.' sections.']);
        }
        $out = [];
        $seen = [];
        foreach ($sections as $i => $section) {
            $normal = $this->section($section, $kind, $pageIds, "sections.$i", allowGlobal: false);
            if ($normal === null) {
                continue;
            }
            if (isset($seen[$normal['id']])) {
                $normal['id'] = Registry::newId();
            }
            $seen[$normal['id']] = true;
            $out[] = $normal;
        }
        $this->throwIfErrors();

        return $out;
    }

    /** One global section (header, footer, announcement) for the theme document. */
    public function global(string $key, mixed $section, string $kind, array $pageIds = []): array
    {
        $this->errors = [];
        $this->siteKind = $kind;
        $section = is_array($section) ? ['type' => $key] + $section : ['type' => $key];
        $normal = $this->section($section, $kind, $pageIds, $key, allowGlobal: true) ?? [];
        $this->throwIfErrors();

        return $normal;
    }

    private function section(mixed $section, string $kind, array $pageIds, string $path, bool $allowGlobal): ?array
    {
        if (! is_array($section)) {
            $this->errors[$path] = 'This section is not in the expected shape.';

            return null;
        }
        $type = $this->registry->get((string) ($section['type'] ?? ''));
        if (! $type || ! in_array($kind, $type->kinds(), true) || ($type->isGlobal() && ! $allowGlobal)) {
            $this->errors[$path.'.type'] = 'This kind of section is not available here.';

            return null;
        }
        $id = is_string($section['id'] ?? null) && preg_match(self::ID, $section['id']) ? $section['id'] : Registry::newId();
        $settings = $this->fields($type->fields(), is_array($section['settings'] ?? null) ? $section['settings'] : [], $pageIds, $path.'.settings');
        // Type-specific checks on the coerced values (e.g. only YouTube or Vimeo for a video).
        foreach ($type->validate($settings) as $key => $message) {
            $this->errors[$path.'.settings.'.$key] = (string) $message;
        }

        $blocks = [];
        $definitions = $type->blocks();
        if ($definitions !== []) {
            $counts = [];
            foreach (array_values(is_array($section['blocks'] ?? null) ? $section['blocks'] : []) as $j => $block) {
                $blockType = is_array($block) ? (string) ($block['type'] ?? '') : '';
                $definition = $definitions[$blockType] ?? null;
                if (! $definition) {
                    $this->errors["$path.blocks.$j.type"] = 'This item is not available in this section.';
                    continue;
                }
                $counts[$blockType] = ($counts[$blockType] ?? 0) + 1;
                if ($counts[$blockType] > $definition['max']) {
                    $this->errors["$path.blocks"] = 'This section holds up to '.$definition['max'].' items.';
                    break;
                }
                $blocks[] = [
                    'id' => is_string($block['id'] ?? null) && preg_match(self::ID, $block['id']) ? $block['id'] : Registry::newId(),
                    'type' => $blockType,
                    'settings' => $this->fields($definition['fields'], is_array($block['settings'] ?? null) ? $block['settings'] : [], $pageIds, "$path.blocks.$j.settings"),
                ];
            }
        }

        // Design controls (design/notes/STYLE.md); kept only when something is set.
        [$style, $styleErrors] = (new SectionStyle)->validate($section['style'] ?? null, self::imageValue(...), $type->key() === 'header');
        foreach ($styleErrors as $key => $message) {
            $this->errors[$path.'.style.'.$key] = $message;
        }

        return [
            'id' => $id,
            'type' => $type->key(),
            'hidden' => (bool) ($section['hidden'] ?? false),
            'settings' => $settings,
            'blocks' => $blocks,
        ] + ($style !== [] ? ['style' => $style] : []);
    }

    /** @param list<Field> $fields */
    private function fields(array $fields, array $input, array $pageIds, string $path): array
    {
        $out = [];
        foreach ($fields as $field) {
            $has = array_key_exists($field->key, $input);
            $value = $has ? $input[$field->key] : $field->defaultValue();
            $out[$field->key] = $this->value($field, $value, $pageIds, "$path.{$field->key}");
        }

        return $out;
    }

    private function value(Field $field, mixed $value, array $pageIds, string $path): mixed
    {
        switch ($field->type) {
            case 'text':
            case 'textarea':
                $text = is_scalar($value) ? trim((string) $value) : '';
                $text = $field->type === 'text' ? preg_replace('/\s+/u', ' ', $text) : str_replace("\r\n", "\n", $text);
                if ($field->isRequired() && $text === '') {
                    $this->errors[$path] = $field->label.' cannot be empty.';
                }
                if (mb_strlen($text) > (int) $field->max()) {
                    $this->errors[$path] = $field->label.' can be up to '.$field->max().' characters.';
                    $text = mb_substr($text, 0, (int) $field->max());
                }

                return $text;

            case 'richtext':
                $html = RichText::clean(is_string($value) ? $value : '');
                if (mb_strlen($html) > (int) $field->max()) {
                    $this->errors[$path] = $field->label.' is too long.';
                }
                if ($field->isRequired() && trim(strip_tags($html)) === '') {
                    $this->errors[$path] = $field->label.' cannot be empty.';
                }

                return $html;

            case 'image':
                return self::imageValue($value);

            case 'link':
                return $this->link($field, $value, $pageIds, $path);

            case 'select':
                $key = is_scalar($value) ? (string) $value : '';

                return array_key_exists($key, $field->options()) ? $key : $field->defaultValue();

            case 'color':
                $key = is_scalar($value) ? (string) $value : '';

                return array_key_exists($key, $field->options()) ? $key : '';

            case 'toggle':
                return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $field->defaultValue();

            case 'range':
                $number = is_numeric($value) ? (int) $value : (int) $field->defaultValue();

                return max((int) $field->min(), min((int) $field->max(), $number));

            case 'products':
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), static fn (int $id) => $id > 0)));

                return array_slice($ids, 0, (int) $field->max());

            case 'page':
                $id = is_numeric($value) ? (int) $value : null;

                return $id !== null && in_array($id, $pageIds, true) ? $id : null;

            case 'project':
            case 'booking_page': // SiteConnections decides whether the site may show it.
                $id = is_numeric($value) ? (int) $value : 0;

                return $id > 0 ? $id : null;

            case 'category':
            case 'collection':
                // Ids only (the editor offers the store's own); a hidden or deleted target shows nothing.
                $id = is_numeric($value) ? (int) $value : 0;

                return $id > 0 && $this->siteKind === SectionType::KIND_STORE ? $id : null;

            case 'categories':
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), static fn (int $id) => $id > 0)));

                return $this->siteKind === SectionType::KIND_STORE ? array_slice($ids, 0, (int) $field->max()) : [];
        }

        return null;
    }

    private function link(Field $field, mixed $value, array $pageIds, string $path): array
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
            [$link, $error] = self::catalogueLink($value, $this->siteKind);
            if ($error !== null) {
                $this->errors[$path] = $error;
            }

            return $link ?? $none;
        }

        return $none;
    }

    private function throwIfErrors(): void
    {
        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }
    }
}
