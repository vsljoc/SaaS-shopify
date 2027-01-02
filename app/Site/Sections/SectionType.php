<?php

declare(strict_types=1);

namespace App\Site\Sections;

/**
 * A kind of section an owner can place on a page (hero, rich text, product grid…) or a global
 * part of every page (announcement, header, footer). Subclasses declare their editable fields,
 * optional repeatable blocks, sample defaults and an optional data loader; the Blade view at
 * resources/views/sites/sections/{key}.blade.php draws it.
 */
abstract class SectionType
{
    public const KIND_STORE = 'ecommerce';
    public const KIND_WEBSITE = 'dynamic_website';

    /** Stable machine name, e.g. "hero". Also the Blade view name. */
    abstract public function key(): string;

    /** Name shown in the section library. */
    abstract public function name(): string;

    /** @return list<Field> */
    abstract public function fields(): array;

    /** Library group: "intro", "text", "media", "commerce", "work", "people", "contact", "layout". */
    public function group(): string
    {
        return 'text';
    }

    /** One line shown under the name in the library. */
    public function description(): string
    {
        return '';
    }

    /** Which site kinds may use it. */
    public function kinds(): array
    {
        return [self::KIND_STORE, self::KIND_WEBSITE];
    }

    /** Global sections live in the theme document, appear on every page and cannot be added to a page. */
    public function isGlobal(): bool
    {
        return false;
    }

    /**
     * Repeatable items inside the section, e.g. FAQ questions or gallery pictures.
     *
     * @return array<string, array{name: string, fields: list<Field>, max: int}>
     */
    public function blocks(): array
    {
        return [];
    }

    /**
     * The heading of one list with every kind of item in page order ("Questions"), for a section whose
     * kinds are mixed freely. Null gives each kind its own list in the editor.
     */
    public function blockList(): ?string
    {
        return null;
    }

    /** Settings for a newly added section (falls back to each field's default). */
    public function defaults(): array
    {
        return [];
    }

    /** Blocks for a newly added section. @return list<array{type: string, settings: array}> */
    public function defaultBlocks(): array
    {
        return [];
    }

    /**
     * Checks beyond each field's own shape and limits, run by SectionValidator on the coerced
     * settings when a page or the theme is saved. Return field key => message for each value to
     * refuse (an empty array accepts the settings).
     *
     * @return array<string, string>
     */
    public function validate(array $settings): array
    {
        return [];
    }

    /**
     * Extra data the view needs (products, projects…). Return null to hide the section, e.g. a
     * product row with nothing published. Runs inside the tenant context.
     */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return [];
    }

    final public function field(string $key): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /** Definition sent to the editor. */
    final public function toArray(): array
    {
        return [
            'key' => $this->key(),
            'name' => $this->name(),
            'group' => $this->group(),
            'description' => $this->description(),
            'global' => $this->isGlobal(),
            'fields' => array_map(static fn (Field $f) => $f->toArray(), $this->fields()),
            'blocks' => array_map(static fn (array $b) => [
                'name' => $b['name'],
                'max' => $b['max'],
                'fields' => array_map(static fn (Field $f) => $f->toArray(), $b['fields']),
            ], $this->blocks()),
            'block_list' => $this->blockList(),
        ];
    }
}
