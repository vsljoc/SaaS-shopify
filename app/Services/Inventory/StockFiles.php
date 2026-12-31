<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Marketplaces without an open connection: their own stock sheet goes in and comes back with our numbers, and
 * their order file is read like orders from an API. CSV only; column names are recognised or typed in.
 */
final class StockFiles
{
    public const MAX_ROWS = 20000;

    private const SKU = ['sku', 'seller sku', 'seller sku code', 'sku id', 'sku code', 'seller sku id', 'supplier sku', 'style id', 'product sku', 'item sku', 'skuid', 'vendor sku'];
    private const STOCK = ['stock', 'inventory', 'quantity', 'qty', 'available stock', 'your stock count', 'stock count', 'stock quantity', 'available quantity', 'inventory count', 'new stock', 'updated stock', 'inventory quantity'];
    private const ORDER = [
        'id' => ['order id', 'sub order no', 'sub order number', 'suborder number', 'suborder id', 'order number', 'order no', 'order release id', 'order item id', 'orderid'],
        'quantity' => ['quantity', 'qty', 'item quantity', 'units', 'ordered quantity'],
        'price' => ['price', 'selling price', 'item price', 'unit price', 'supplier discounted price', 'supplier discounted price incl gst and commision', 'final amount', 'mrp'],
        'date' => ['order date', 'ordered on', 'date', 'order created date', 'created on', 'purchase date'],
        'status' => ['status', 'order status', 'reason for credit entry', 'order item status'],
        'title' => ['product name', 'product', 'title', 'item name', 'product title'],
    ];

    public function __construct(private readonly StockBook $book, private readonly OrderBook $orders, private readonly ChannelSync $sync) {}

    /** Every product with what may be sold. @return iterable<list<string>> */
    public function stockRows(Channel $channel): iterable
    {
        yield ['SKU', 'Product', 'Stock'];
        $names = $this->skuNames($channel);
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->orderBy('name')->orderBy('id')->lazy(500) as $item) {
            yield [self::safe($names[$item->id] ?? $item->sku), self::safe($item->name), (string) $item->available()];
        }
    }

    /**
     * The marketplace's own sheet with the stock column filled in; every other cell stays as it was.
     *
     * @return array{csv: string, filled: int, unknown: list<string>}
     */
    public function fill(Channel $channel, string $csv, ?string $skuColumn = null, ?string $stockColumn = null): array
    {
        [$rows, $delimiter] = $this->read($csv);
        [$head, $at] = $this->header($rows, ['sku' => $skuColumn ? [$skuColumn] : self::SKU, 'stock' => $stockColumn ? [$stockColumn] : self::STOCK], ['sku', 'stock']);
        $stock = [];
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->lazyById(500) as $item) {
            $stock[mb_strtolower($item->sku)] = $item->available();
        }
        // A listing with its own SKU follows the product it is linked to.
        foreach ($channel->listings()->live()->whereNotNull('item_id')->with('item')->get() as $listing) {
            $stock[mb_strtolower($listing->sku)] = $listing->item->available();
        }
        $filled = 0;
        $unknown = [];
        foreach ($rows as $i => $row) {
            $sku = trim($row[$at['sku']] ?? '');
            if ($i <= $head || $sku === '') {
                continue;
            }
            if (isset($stock[mb_strtolower($sku)])) {
                $rows[$i] = array_pad($row, $at['stock'] + 1, '');
                $rows[$i][$at['stock']] = (string) $stock[mb_strtolower($sku)];
                $filled++;
            } else {
                $unknown[] = $sku;
            }
        }
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, $delimiter, '"', '');
        }
        rewind($out);

        return ['csv' => (string) stream_get_contents($out), 'filled' => $filled, 'unknown' => array_values(array_unique($unknown))];
    }

    /**
     * Orders from a file. The same file twice changes nothing.
     *
     * @return array{new: int, known: int, early: int, unknown: list<string>, skipped: int}
     */
    public function orders(Channel $channel, string $csv): array
    {
        [$rows] = $this->read($csv);
        [$head, $at] = $this->header($rows, ['sku' => self::SKU] + self::ORDER, ['sku', 'id', 'quantity']);
        $orders = [];
        $skipped = 0;
        foreach ($rows as $i => $row) {
            if ($i <= $head) {
                continue;
            }
            $cell = static fn (string $name): string => trim((string) ($row[$at[$name] ?? -1] ?? ''));
            $quantity = (int) $this->number($cell('quantity'));
            if ($cell('id') === '' || $cell('sku') === '' || $quantity < 1 || $quantity > 100000) {
                $skipped += array_filter($row, static fn ($c): bool => trim((string) $c) !== '') === [] ? 0 : 1;
                continue;
            }
            $id = $cell('id');
            $status = $this->status($cell('status'));
            $orders[$id] ??= ['id' => $id, 'number' => $id, 'status' => $status, 'currency' => 'INR', 'ordered_at' => $this->date($cell('date')), 'lines' => []];
            $line = $id.'|'.mb_strtolower($cell('sku'));
            // The same SKU twice in one order is one line with both quantities.
            $orders[$id]['lines'][$line] = ['id' => mb_strtolower($cell('sku')), 'sku' => $cell('sku'), 'title' => $cell('title'), 'status' => $status,
                'quantity' => ($orders[$id]['lines'][$line]['quantity'] ?? 0) + $quantity, 'price_minor' => (int) round($this->number($cell('price')) * 100)];
        }
        $result = ['new' => 0, 'known' => 0, 'early' => 0, 'unknown' => [], 'skipped' => $skipped];
        foreach ($orders as $order) {
            $order['lines'] = array_values($order['lines']);
            $done = $this->orders->record($channel, $order);
            $result[$done['new'] ? 'new' : 'known']++;
            $result['early'] += $done['new'] && $order['ordered_at']->lessThan($channel->counting_from) ? 1 : 0;
            array_push($result['unknown'], ...$done['unknown']);
        }
        $result['unknown'] = array_values(array_unique($result['unknown']));
        $channel->update(['orders_checked_at' => now()]);
        $this->sync->announce();

        return $result;
    }

    // -------------------------------------------------------------------------------------------

    /** "Rs. 1,250.50" is 1250.5 and "2.0" is 2. */
    private function number(string $text): float
    {
        return preg_match('/-?\d+(\.\d+)?/', str_replace(',', '', $text), $m) === 1 ? (float) $m[0] : 0.0;
    }

    /** @return array{0: list<list<string>>, 1: string} rows and the separator the file uses */
    private function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (str_starts_with($csv, "PK\x03\x04") || str_starts_with($csv, "\xD0\xCF\x11\xE0")) {
            throw ValidationException::withMessages(['file' => 'This is an Excel file. Open it, choose File → Save as → CSV, and upload that file.']);
        }
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($csv, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(static fn (string $d): int => substr_count($first, $d))->first();
        $in = fopen('php://temp', 'r+');
        fwrite($in, $csv);
        rewind($in);
        $rows = [];
        while (($row = fgetcsv($in, null, $delimiter, '"', '')) !== false) {
            $rows[] = array_map('strval', $row);
            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'This file has more than '.number_format(self::MAX_ROWS).' rows. Split it and upload the parts.']);
            }
        }

        return [$rows, $delimiter];
    }

    /**
     * Finds the row with the column names: some sheets have a few lines of explanation above it.
     *
     * @param  array<string, list<string>>  $names
     * @param  list<string>  $needed
     * @return array{0: int, 1: array<string, int>}
     */
    private function header(array $rows, array $names, array $needed): array
    {
        $clean = static fn (string $cell): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($cell)));
        foreach (array_slice($rows, 0, 15, true) as $i => $row) {
            $cells = array_map($clean, $row);
            $at = [];
            foreach ($names as $name => $words) {
                foreach ($words as $word) {
                    $found = array_search($clean($word), $cells, true);
                    if ($found !== false) {
                        $at[$name] = $found;
                        break;
                    }
                }
            }
            if (array_diff($needed, array_keys($at)) === []) {
                return [$i, $at];
            }
        }
        $words = ['sku' => 'SKU', 'stock' => 'stock', 'id' => 'order number', 'quantity' => 'quantity'];
        throw ValidationException::withMessages(['file' => 'We need columns for '.implode(', ', array_map(static fn (string $n): string => $words[$n], $needed)).' and could not find them all in this file. Check the column names in its first rows.']);
    }

    private function status(string $text): string
    {
        $text = str_replace(['_', '-'], ' ', mb_strtolower($text));

        return match (true) {
            str_contains($text, 'cancel') => Order::CANCELLED,
            str_contains($text, 'return'), str_contains($text, 'rto') => Order::RETURNED,
            preg_match('/unshipped|ready|pending|await|\bnot\b|\bto (be|ship|dispatch)\b/', $text) === 1 => Order::OPEN,
            str_contains($text, 'ship'), str_contains($text, 'deliver'), str_contains($text, 'dispatch') => Order::SHIPPED,
            default => Order::OPEN,
        };
    }

    /** Dates in these files are Indian: day before month. Without one, the order counts as placed now. */
    private function date(string $text): CarbonImmutable
    {
        if ($text === '') {
            return CarbonImmutable::now();
        }
        try {
            $date = preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})(.*)$#', $text, $m)
                ? CarbonImmutable::parse($m[3].'-'.$m[2].'-'.$m[1].$m[4], 'Asia/Kolkata') : CarbonImmutable::parse($text, 'Asia/Kolkata');
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The date "'.mb_substr($text, 0, 40).'" could not be read. Use a form like 2027-01-31.']);
        }

        // A date without a time means that day, also the hours after the connection was made.
        return preg_match('/\d:\d/', $text) ? $date : $date->endOfDay()->min(CarbonImmutable::now())->max($date);
    }

    /** What this marketplace calls each product, where it differs. @return array<int, string> */
    private function skuNames(Channel $channel): array
    {
        return $channel->listings()->live()->whereNotNull('item_id')->where('sku', '<>', '')->pluck('sku', 'item_id')->all();
    }

    /** A cell that starts like a formula would run when the file is opened in a spreadsheet. */
    public static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
