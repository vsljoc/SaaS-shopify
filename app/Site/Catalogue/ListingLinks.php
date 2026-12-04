<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

/**
 * Addresses inside one listing: the next page, each filter chip (the listing without that value),
 * "Clear all", and the hidden inputs that carry the other choices through the filter and sort
 * forms. Query shape: sort, min, max, in_stock, o[Option][]=Value, page, plus kept values (q).
 */
final class ListingLinks
{
    /**
     * @param  array{sort: string, min: ?int, max: ?int, in_stock: bool, options: array<string, list<string>>, page: int}  $state
     * @param  array<string, string>  $keep
     */
    public function __construct(
        private readonly string $path,
        private readonly array $state,
        private readonly array $keep,
        private readonly string $defaultSort,
    ) {}

    public function page(int $page): string
    {
        return $this->url($this->state, $page);
    }

    /** The listing with only the kept values and the sort. */
    public function clear(): string
    {
        return $this->url(['min' => null, 'max' => null, 'in_stock' => false, 'options' => []] + $this->state);
    }

    /** Number of filter values in use (each option value, the price range, in stock). */
    public function count(): int
    {
        return array_sum(array_map('count', $this->state['options']))
            + (($this->state['min'] !== null || $this->state['max'] !== null) ? 1 : 0)
            + ($this->state['in_stock'] ? 1 : 0);
    }

    /** Removable chips for the filters in use. @return list<array{label: string, url: string}> */
    public function chips(): array
    {
        $chips = [];
        foreach ($this->state['options'] as $name => $values) {
            foreach ($values as $value) {
                $options = $this->state['options'];
                $options[$name] = array_values(array_diff($values, [$value]));
                if ($options[$name] === []) {
                    unset($options[$name]);
                }
                $chips[] = ['label' => $value, 'name' => $name, 'url' => $this->url(['options' => $options] + $this->state)];
            }
        }
        if ($this->state['min'] !== null || $this->state['max'] !== null) {
            $chips[] = ['label' => ProductListing::priceLabel($this->state['min'], $this->state['max']), 'name' => 'Price', 'url' => $this->url(['min' => null, 'max' => null] + $this->state)];
        }
        if ($this->state['in_stock']) {
            $chips[] = ['label' => 'In stock', 'name' => 'Availability', 'url' => $this->url(['in_stock' => false] + $this->state)];
        }

        return $chips;
    }

    /**
     * Hidden inputs for the sort form (the filters and kept values) and for the filter form (the
     * sort and kept values).
     *
     * @return array{sort: list<array{0: string, 1: string}>, filters: list<array{0: string, 1: string}>}
     */
    public function hidden(): array
    {
        $kept = [];
        foreach ($this->keep as $name => $value) {
            $kept[] = [$name, $value];
        }
        $filters = $kept;
        if ($this->state['sort'] !== $this->defaultSort) {
            $filters[] = ['sort', $this->state['sort']];
        }
        $sort = $kept;
        foreach ($this->state['options'] as $name => $values) {
            foreach ($values as $value) {
                $sort[] = ['o['.$name.'][]', $value];
            }
        }
        if ($this->state['min'] !== null) {
            $sort[] = ['min', (string) $this->state['min']];
        }
        if ($this->state['max'] !== null) {
            $sort[] = ['max', (string) $this->state['max']];
        }
        if ($this->state['in_stock']) {
            $sort[] = ['in_stock', '1'];
        }

        return ['sort' => $sort, 'filters' => $filters];
    }

    private function url(array $state, ?int $page = null): string
    {
        $params = $this->keep;
        if ($state['sort'] !== $this->defaultSort) {
            $params['sort'] = $state['sort'];
        }
        foreach ($state['options'] as $name => $values) {
            if ($values !== []) {
                $params['o'][$name] = array_values($values);
            }
        }
        if ($state['min'] !== null) {
            $params['min'] = $state['min'];
        }
        if ($state['max'] !== null) {
            $params['max'] = $state['max'];
        }
        if ($state['in_stock']) {
            $params['in_stock'] = 1;
        }
        if ($page !== null && $page > 1) {
            $params['page'] = $page;
        }
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return $this->path.($query !== '' ? '?'.$query : '');
    }
}
