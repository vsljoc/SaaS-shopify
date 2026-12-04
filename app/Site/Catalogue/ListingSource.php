<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

/**
 * Which products a listing starts from, before the shopper's filters: the whole shop, a category
 * with everything below it, a collection in the owner's order, or a search.
 */
final class ListingSource
{
    /** @param list<int> $categoryIds */
    private function __construct(
        public readonly string $kind,
        public readonly ?int $categoryId = null,
        public readonly array $categoryIds = [],
        public readonly ?int $collectionId = null,
        public readonly string $search = '',
    ) {}

    public static function all(): self
    {
        return new self('all');
    }

    /** @param list<int> $withDescendants the category and every public category below it */
    public static function category(int $id, array $withDescendants): self
    {
        return new self('category', $id, array_values(array_unique(array_map('intval', $withDescendants ?: [$id]))));
    }

    public static function collection(int $id): self
    {
        return new self('collection', collectionId: $id);
    }

    /** @param list<int> $publicCategoryIds categories whose names the search may match */
    public static function search(string $query, array $publicCategoryIds = []): self
    {
        return new self('search', categoryIds: array_values(array_map('intval', $publicCategoryIds)), search: $query);
    }

    /** Sort keys and labels this listing offers; the first is the default. @return array<string, string> */
    public function sorts(): array
    {
        $first = match ($this->kind) {
            'search' => ['relevance' => 'Best match'],
            'collection' => ['featured' => 'Our pick'],
            default => ['featured' => 'Featured'],
        };

        return $first + [
            'newest' => 'Newest first',
            'price_low' => 'Price, low to high',
            'price_high' => 'Price, high to low',
            'name' => 'Name, A to Z',
        ];
    }

    public function defaultSort(): string
    {
        return (string) array_key_first($this->sorts());
    }
}
