<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Pure rules for product options and variants (no database):
 * - every combination of the options' values is one variant, in option and value order;
 * - a product without options has one variant titled "Default" with no option values;
 * - when the options change, existing variants are kept by exact match (labels compared without
 *   case), then by the id the form sent (a renamed value), then carried over to the first
 *   combination they fit (an added option: "Indigo" becomes "Indigo / S"); variants that collapse
 *   into one (a removed option) add their stock to it, so no stock is lost.
 * resources/js/catalogue.js applies the same carry-over in the browser.
 */
final class VariantPlanner
{
    public const DEFAULT_TITLE = 'Default';

    /**
     * @param  list<array{name: string, values: list<array{label: string, swatch?: ?string}>}>  $options
     * @return list<array{values: array<string, string>, labels: list<string>, title: string}>
     */
    public static function combinations(array $options): array
    {
        $options = array_values(array_filter($options, static fn (array $o): bool => ($o['values'] ?? []) !== []));
        if ($options === []) {
            return [['values' => [], 'labels' => [], 'title' => self::DEFAULT_TITLE]];
        }
        $combos = [[]];
        foreach ($options as $option) {
            $next = [];
            foreach ($combos as $partial) {
                foreach ($option['values'] as $value) {
                    $next[] = $partial + [$option['name'] => $value['label']];
                }
            }
            $combos = $next;
        }

        return array_map(static fn (array $values): array => [
            'values' => $values,
            'labels' => array_values($values),
            'title' => self::title(array_values($values)),
        ], $combos);
    }

    /** Number of variants the options make, without building them. */
    public static function count(array $options): int
    {
        $count = 1;
        $any = false;
        foreach ($options as $option) {
            $n = count($option['values'] ?? []);
            if ($n > 0) {
                $count *= $n;
                $any = true;
            }
        }

        return $any ? $count : 1;
    }

    /** @param  list<string>  $labels */
    public static function title(array $labels): string
    {
        return $labels === [] ? self::DEFAULT_TITLE : implode(' / ', $labels);
    }

    /** Order-independent, case-insensitive identity of a set of option values. */
    public static function key(array $values): string
    {
        $norm = [];
        foreach ($values as $name => $label) {
            $norm[mb_strtolower(trim((string) $name))] = mb_strtolower(trim((string) $label));
        }
        ksort($norm);

        return json_encode($norm, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** True when every option the two share has the same value (no shared options: true). */
    public static function compatible(array $a, array $b): bool
    {
        $lowerB = [];
        foreach ($b as $name => $label) {
            $lowerB[mb_strtolower(trim((string) $name))] = mb_strtolower(trim((string) $label));
        }
        foreach ($a as $name => $label) {
            $name = mb_strtolower(trim((string) $name));
            if (array_key_exists($name, $lowerB) && $lowerB[$name] !== mb_strtolower(trim((string) $label))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Which existing variant each combination keeps.
     *
     * @param  list<array{values: array<string, string>}>  $combos
     * @param  list<array{id: int, option_values: array, stock_quantity: int}>  $existing  in position order
     * @param  array<int, int>  $requestedIds  combination index => existing variant id the form sent
     * @return array{targets: list<array{source: ?int, how: ?string, extra_stock: int}>, delete: list<int>}
     *         how: exact | id | carried; extra_stock: stock of variants merged into this one
     */
    public static function match(array $combos, array $existing, array $requestedIds = []): array
    {
        $targets = array_map(static fn (): array => ['source' => null, 'how' => null, 'extra_stock' => 0], $combos);
        $byId = [];
        foreach ($existing as $variant) {
            $byId[(int) $variant['id']] = $variant;
        }
        $claimed = [];

        // 1. Same option values.
        foreach ($combos as $i => $combo) {
            $key = self::key($combo['values']);
            foreach ($existing as $variant) {
                $id = (int) $variant['id'];
                if (! isset($claimed[$id]) && self::key((array) $variant['option_values']) === $key) {
                    $targets[$i] = ['source' => $id, 'how' => 'exact', 'extra_stock' => 0];
                    $claimed[$id] = true;
                    break;
                }
            }
        }
        // 2. The id the form kept on a row whose value was renamed.
        foreach ($requestedIds as $i => $id) {
            $id = (int) $id;
            if (isset($targets[$i]) && $targets[$i]['source'] === null && isset($byId[$id]) && ! isset($claimed[$id])) {
                $targets[$i] = ['source' => $id, 'how' => 'id', 'extra_stock' => 0];
                $claimed[$id] = true;
            }
        }
        // 3. Carry the rest to the first combination they fit; merge when one already took it.
        $delete = [];
        foreach ($existing as $variant) {
            $id = (int) $variant['id'];
            if (isset($claimed[$id])) {
                continue;
            }
            $values = (array) $variant['option_values'];
            $target = null;
            foreach ($combos as $i => $combo) {
                if ($targets[$i]['source'] === null && self::compatible($values, $combo['values'])) {
                    $target = $i;
                    break;
                }
            }
            if ($target !== null) {
                $targets[$target] = ['source' => $id, 'how' => 'carried', 'extra_stock' => 0];
                $claimed[$id] = true;
                continue;
            }
            foreach ($combos as $i => $combo) {
                if ($targets[$i]['how'] === 'carried' && self::compatible($values, $combo['values'])) {
                    $target = $i;
                    break;
                }
            }
            if ($target !== null) {
                $targets[$target]['extra_stock'] += max(0, (int) $variant['stock_quantity']);
            }
            $delete[] = $id;
        }

        return ['targets' => array_values($targets), 'delete' => $delete];
    }
}
