<?php

declare(strict_types=1);

namespace App\Site\Sections;

/**
 * One editable setting of a section or block. The same definition drives server validation
 * (SectionValidator), the editor's settings panel (toArray) and default content.
 *
 * Stored value shapes:
 *   text, textarea  string (plain; always escaped on output)
 *   richtext        string (sanitised HTML: p, br, strong, em, a, ul, ol, li, h2, h3)
 *   image           int media id, "demo:<name>" (template sample art) or null
 *   link            {kind: "page"|"url"|"none", page: ?int, url: ?string}, or on stores
 *                   {kind: "category"|"collection"|"product", page: null, url: null, id: int}
 *   select          one of the option keys
 *   toggle          bool
 *   range           int clamped to min..max
 *   color           one of the preset keys ("" = template default)
 *   products        list<int> product ids (max n)
 *   page            ?int page id
 *   project         ?int project id (null = the newest published project)
 *   category        ?int category id (stores)
 *   categories      list<int> category ids (max n, default 12; stores)
 *   collection      ?int collection id (stores)
 *   booking_page    ?int booking page id of the calendar (null = every booking page of the site)
 */
final class Field
{
    public const TYPES = ['text', 'textarea', 'richtext', 'image', 'link', 'select', 'toggle', 'range', 'color', 'products', 'page', 'project', 'category', 'categories', 'collection', 'booking_page'];

    /** Link kinds; the last three point into a store's catalogue. */
    public const LINK_KINDS = ['none', 'page', 'url', 'category', 'collection', 'product'];
    public const CATALOGUE_LINK_KINDS = ['category', 'collection', 'product'];

    private bool $required = false;
    private ?string $help = null;
    private ?int $max = null;
    private array $options = [];
    private ?int $min = null;
    private int $step = 1;
    private mixed $default = null;
    private bool $inline = false;

    private function __construct(
        public readonly string $type,
        public readonly string $key,
        public readonly string $label,
    ) {}

    public static function text(string $key, string $label, int $max = 160): self
    {
        $f = new self('text', $key, $label);
        $f->max = $max;
        $f->inline = true;
        $f->default = '';

        return $f;
    }

    public static function textarea(string $key, string $label, int $max = 600): self
    {
        $f = new self('textarea', $key, $label);
        $f->max = $max;
        $f->inline = true;
        $f->default = '';

        return $f;
    }

    public static function richtext(string $key, string $label, int $max = 8000): self
    {
        $f = new self('richtext', $key, $label);
        $f->max = $max;
        $f->default = '';

        return $f;
    }

    public static function image(string $key, string $label): self
    {
        return new self('image', $key, $label);
    }

    public static function link(string $key, string $label): self
    {
        $f = new self('link', $key, $label);
        $f->default = ['kind' => 'none', 'page' => null, 'url' => null];

        return $f;
    }

    /** @param array<string, string> $options key => label */
    public static function select(string $key, string $label, array $options, ?string $default = null): self
    {
        $f = new self('select', $key, $label);
        $f->options = $options;
        $f->default = $default ?? array_key_first($options);

        return $f;
    }

    public static function toggle(string $key, string $label, bool $default = true): self
    {
        $f = new self('toggle', $key, $label);
        $f->default = $default;

        return $f;
    }

    public static function range(string $key, string $label, int $min, int $max, int $default, int $step = 1): self
    {
        $f = new self('range', $key, $label);
        $f->min = $min;
        $f->max = $max;
        $f->step = $step;
        $f->default = $default;

        return $f;
    }

    /** A colour preset from the site's palette ("" keeps the template's own colour). */
    public static function color(string $key, string $label): self
    {
        $f = new self('color', $key, $label);
        $f->options = ['' => 'Template default', 'accent' => 'Accent', 'ink' => 'Dark', 'surface' => 'Light', 'canvas' => 'Background'];
        $f->default = '';

        return $f;
    }

    public static function products(string $key, string $label, int $max = 12): self
    {
        $f = new self('products', $key, $label);
        $f->max = $max;
        $f->default = [];

        return $f;
    }

    public static function page(string $key, string $label): self
    {
        return new self('page', $key, $label);
    }

    /** One project of a website (stored as its id); null lets the section pick the newest. */
    public static function project(string $key, string $label): self
    {
        return new self('project', $key, $label);
    }

    /** One category of a store (stored as its id); null when none is chosen. */
    public static function category(string $key, string $label): self
    {
        return new self('category', $key, $label);
    }

    /** Categories of a store in the owner's order (ids, at most $max). */
    public static function categories(string $key, string $label, int $max = 12): self
    {
        $f = new self('categories', $key, $label);
        $f->max = $max;
        $f->default = [];

        return $f;
    }

    /** One collection of a store (stored as its id); null when none is chosen. */
    public static function collection(string $key, string $label): self
    {
        return new self('collection', $key, $label);
    }

    /** One booking page of the calendar (stored as its id); null shows all booking pages of the site. */
    public static function bookingPage(string $key, string $label): self
    {
        return new self('booking_page', $key, $label);
    }

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /** Plain-text fields that can be typed straight into the live preview. */
    public function isInline(): bool
    {
        return $this->inline;
    }

    public function max(): ?int
    {
        return $this->max;
    }

    public function min(): ?int
    {
        return $this->min;
    }

    public function options(): array
    {
        return $this->options;
    }

    public function defaultValue(): mixed
    {
        return $this->default;
    }

    /** Definition sent to the editor (no server-only details). */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'key' => $this->key,
            'label' => $this->label,
            'help' => $this->help,
            'required' => $this->required ?: null,
            'max' => $this->max,
            'min' => $this->min,
            'step' => $this->type === 'range' ? $this->step : null,
            'options' => $this->options ?: null,
            'default' => $this->default,
            'inline' => $this->inline ?: null,
        ], static fn ($v) => $v !== null);
    }
}
