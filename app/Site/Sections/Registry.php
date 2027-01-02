<?php

declare(strict_types=1);

namespace App\Site\Sections;

use InvalidArgumentException;

/**
 * The allowlisted section library. Only types registered here can be stored, edited or rendered.
 * Add a type by creating a class in App\Site\Sections\Types and listing it in TYPES.
 */
final class Registry
{
    /** @var list<class-string<SectionType>> */
    private const TYPES = [
        Types\Announcement::class,
        Types\Header::class,
        Types\Footer::class,
        Types\Hero::class,
        Types\Slideshow::class,
        Types\StaySearch::class,
        Types\AppBanner::class,
        Types\RichText::class,
        Types\ImageWithText::class,
        Types\ImageBanner::class,
        Types\Gallery::class,
        Types\Showcase::class,
        Types\PromoBanners::class,
        Types\Video::class,
        Types\Features::class,
        Types\Bento::class,
        Types\Faq::class,
        Types\MenuBoard::class,
        Types\DatesList::class,
        Types\PropertyList::class,
        Types\LinkList::class,
        Types\Testimonials::class,
        Types\TrustCards::class,
        Types\Team::class,
        Types\LogoStrip::class,
        Types\FeaturedProducts::class,
        Types\CategoryTiles::class,
        Types\ProductTabs::class,
        Types\CollectionRow::class,
        Types\Countdown::class,
        Types\RestaurantList::class,
        Types\Projects::class,
        Types\FeaturedProject::class,
        Types\Proof::class,
        Types\Contact::class,
        Types\CustomForm::class,
        Types\BookingTypes::class,
        Types\Signup::class,
        Types\StayEnquiry::class,
        Types\Spacer::class,
    ];

    /** @var array<string, SectionType>|null */
    private ?array $types = null;

    /** @return array<string, SectionType> */
    public function all(): array
    {
        if ($this->types === null) {
            $this->types = [];
            foreach (self::TYPES as $class) {
                $type = new $class;
                if (isset($this->types[$type->key()])) {
                    throw new InvalidArgumentException('Duplicate section key '.$type->key());
                }
                $this->types[$type->key()] = $type;
            }
        }

        return $this->types;
    }

    public function get(string $key): ?SectionType
    {
        return $this->all()[$key] ?? null;
    }

    /** Types an owner of this kind of site can add to pages. @return array<string, SectionType> */
    public function forKind(string $kind): array
    {
        return array_filter($this->all(), static fn (SectionType $t) => ! $t->isGlobal() && in_array($kind, $t->kinds(), true));
    }

    /** @return array<string, SectionType> */
    public function globals(): array
    {
        return array_filter($this->all(), static fn (SectionType $t) => $t->isGlobal());
    }

    /** Definitions for the editor's library and settings panel. */
    public function definitions(string $kind): array
    {
        return array_values(array_map(
            static fn (SectionType $t) => $t->toArray(),
            array_filter($this->all(), static fn (SectionType $t) => in_array($kind, $t->kinds(), true)),
        ));
    }

    /** A new section of this type with its defaults, ready to insert. */
    public function make(string $key, ?string $id = null): array
    {
        $type = $this->get($key) ?? throw new InvalidArgumentException('Unknown section '.$key);
        $settings = [];
        foreach ($type->fields() as $field) {
            $settings[$field->key] = $field->defaultValue();
        }
        $settings = array_replace($settings, $type->defaults());
        $blocks = [];
        foreach ($type->defaultBlocks() as $block) {
            $blocks[] = ['id' => self::newId(), 'type' => $block['type'], 'settings' => $block['settings']];
        }

        return ['id' => $id ?? self::newId(), 'type' => $key, 'hidden' => false, 'settings' => $settings, 'blocks' => $blocks];
    }

    public static function newId(): string
    {
        return 's'.bin2hex(random_bytes(5));
    }
}
