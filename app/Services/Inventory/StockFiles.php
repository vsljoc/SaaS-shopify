<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use App\Platform\MarketplaceCatalog;
use App\Support\XlsxFile;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Marketplaces without an open connection: their own stock sheet goes in and comes back with our numbers, and
 * their order file is read like orders from an API. Excel (.xlsx) or CSV; column names are recognised or typed in.
 */
final class StockFiles
{
    public const MAX_ROWS = 20000;

    /** The names of the columns stand somewhere in these first rows. */
    private const TOP = 15;

    private const SKU = ['sku', 'seller sku', 'seller sku code', 'sku id', 'sku code', 'seller sku id', 'supplier sku', 'style id', 'product sku', 'item sku', 'skuid', 'vendor sku', 'custom label', 'custom label sku'];
    private const STOCK = ['stock', 'inventory', 'quantity', 'qty', 'available stock', 'your stock count', 'stock count', 'stock quantity', 'available quantity', 'inventory count', 'new stock', 'updated stock', 'inventory quantity'];
    private const PRICE = ['selling price', 'your selling price', 'price', 'sale price', 'your price', 'meesho price', 'discounted price', 'offer price', 'item price', 'standard price', 'new price', 'start price'];
    private const ORDER = [
        'id' => ['order id', 'sub order no', 'sub order number', 'suborder number', 'suborder id', 'order number', 'order no', 'order release id', 'order item id', 'orderid', 'po', 'purchase order id'],
        'quantity' => ['quantity', 'qty', 'item quantity', 'units', 'ordered quantity'],
        'price' => ['price', 'selling price', 'item price', 'unit price', 'supplier discounted price', 'supplier discounted price incl gst and commision', 'final amount', 'mrp', 'sold for', 'item cost'],
        'date' => ['order date', 'ordered on', 'date', 'order created date', 'created on', 'purchase date', 'sale date'],
        'status' => ['status', 'order status', 'reason for credit entry', 'order item status'],
        'title' => ['product name', 'product', 'title', 'item name', 'product title', 'item title', 'item description'],
    ];

    public function __construct(private readonly StockBook $book, private readonly OrderBook $orders, private readonly ChannelSync $sync) {}

    /** Every product with what may be sold: SKU, name, pieces. @return iterable<array{0: string, 1: string, 2: int}> */
    public function stockRows(Channel $channel): iterable
    {
        $names = $this->skuNames($channel);
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->with('parts')->orderBy('name')->orderBy('id')->lazy(500) as $item) {
            yield [$names[$item->id] ?? $item->sku, $item->name, $item->available()];
        }
    }

    /**
     * The marketplace's own sheet with the stock column filled in; every other cell stays as it was.
     *
     * @param  string  $path  the uploaded file
     * @return array{file: string, type: string, filled: int, unknown: list<string>}
     */
    public function fill(Channel $channel, string $path, ?string $skuColumn = null, ?string $stockColumn = null): array
    {
        return $this->fillIn($path, ['sku' => $skuColumn ? [$skuColumn] : self::SKU, 'stock' => $stockColumn ? [$stockColumn] : self::STOCK], $this->offered($channel));
    }

    /** The same with our prices in its price column. Products without a price stay as they are. */
    public function fillPrices(Channel $channel, string $path, ?string $skuColumn = null, ?string $priceColumn = null): array
    {
        return $this->fillIn($path, ['sku' => $skuColumn ? [$skuColumn] : self::SKU, 'price' => $priceColumn ? [$priceColumn] : self::PRICE], $this->asked($channel));
    }

    /** Every product with a price there: SKU, name, price. @return iterable<array{0: string, 1: string, 2: int}> */
    public function priceRows(Channel $channel): iterable
    {
        $names = $this->skuNames($channel);
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->whereNotNull('price_minor')->orderBy('name')->orderBy('id')->lazy(500) as $item) {
            $price = Prices::there($channel, $item);
            if ($price !== null) {
                yield [$names[$item->id] ?? $item->sku, $item->name, $price];
            }
        }
    }

    /** What this channel asks for each product, by the SKU in lower case. @return array<string, int|float> */
    private function asked(Channel $channel): array
    {
        $prices = [];
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->whereNotNull('price_minor')->lazyById(500) as $item) {
            $prices[mb_strtolower($item->sku)] = Prices::there($channel, $item);
        }
        foreach ($channel->listings()->live()->whereNotNull('item_id')->with('item')->get() as $listing) {
            $prices[mb_strtolower($listing->sku)] = Prices::there($channel, $listing->item);
        }

        return array_map(static fn (int $minor): int|float => $minor % 100 === 0 ? intdiv($minor, 100) : $minor / 100, array_filter($prices));
    }

    /**
     * @param  array<string, list<string>>  $names  the SKU column and the one to fill
     * @param  array<string, int|float>  $stock  what to write, by SKU in lower case
     */
    private function fillIn(string $path, array $names, array $stock): array
    {
        $needed = array_keys($names);
        $to = $needed[1];
        $filled = 0;
        $unknown = [];
        if ($excel = $this->excel($path)) {
            return $this->reading(function () use ($excel, $names, $stock, $needed, $to): array {
                [$part, $rows, , $at] = $this->sheet($excel, $names, $needed);
                $numbers = $unknown = [];
                foreach ($rows as $n => $row) {
                    $sku = $row[$at['sku']] ?? '';
                    if (isset($stock[mb_strtolower($sku)])) {
                        $numbers[$n] = $stock[mb_strtolower($sku)];
                    } elseif ($sku !== '') {
                        $unknown[] = $sku;
                    }
                }

                return ['file' => $numbers === [] ? '' : $excel->withNumbers($part, $at[$to], $numbers), 'type' => $excel->hasMacros() ? 'xlsm' : 'xlsx', 'filled' => count($numbers), 'unknown' => array_values(array_unique($unknown))];
            });
        }
        [$rows, $delimiter] = $this->read((string) file_get_contents($path));
        [$head, $at] = $this->header($rows, $names, $needed);
        foreach ($rows as $i => $row) {
            $sku = trim($row[$at['sku']] ?? '');
            if ($i <= $head || $sku === '') {
                continue;
            }
            if (isset($stock[mb_strtolower($sku)])) {
                $rows[$i] = array_pad($row, $at[$to] + 1, '');
                $rows[$i][$at[$to]] = (string) $stock[mb_strtolower($sku)];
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

        return ['file' => (string) stream_get_contents($out), 'type' => 'csv', 'filled' => $filled, 'unknown' => array_values(array_unique($unknown))];
    }

    /**
     * Orders from a file. The same file twice changes nothing.
     *
     * @param  string  $path  the uploaded file
     * @return array{new: int, known: int, early: int, unknown: list<string>, skipped: int}
     */
    public function orders(Channel $channel, string $path): array
    {
        [$names, $needed] = [['sku' => self::SKU] + self::ORDER, ['sku', 'id', 'quantity']];
        if ($excel = $this->excel($path)) {
            [, $rows, $head, $at] = $this->reading(fn (): array => $this->sheet($excel, $names, $needed));
        } else {
            [$rows] = $this->read((string) file_get_contents($path));
            [$head, $at] = $this->header($rows, $names, $needed);
        }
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
            $orders[$id] ??= ['id' => $id, 'number' => $id, 'status' => $status, 'currency' => $this->currency($channel, $cell('price')), 'ordered_at' => $this->date($cell('date')), 'lines' => []];
            $line = $id.'|'.mb_strtolower($cell('sku'));
            // The same SKU twice in one order is one line with both quantities.
            $orders[$id]['lines'][$line] = ['id' => mb_strtolower($cell('sku')), 'sku' => $cell('sku'), 'title' => $cell('title'), 'status' => $status,
                'quantity' => ($orders[$id]['lines'][$line]['quantity'] ?? 0) + $quantity, 'price_minor' => (int) round($this->number($cell('price')) * 100)];
        }
        $result = ['new' => 0, 'known' => 0, 'early' => 0, 'unknown' => [], 'skipped' => $skipped];
        // Whoever moved from files to a direct connection may still have orders in the file that came in by themselves.
        $there = Order::query()->where('counted', true)->whereIn('channel_id', Channel::query()->where('workspace_id', $channel->workspace_id)->where('kind', $channel->kind)->whereKeyNot($channel->id)
            ->whereIn('kind', MarketplaceCatalog::bySignIn())->select('id'));
        foreach (array_chunk(array_map('strval', array_keys($orders)), 5000) as $ids) {
            foreach ((clone $there)->whereIn('external_id', $ids)->pluck('external_id') as $id) {
                unset($orders[$id]);
                $result['known']++;
            }
        }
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

    /** The sign at the price; without one the money most sellers there are paid in. */
    private function currency(Channel $channel, string $price): string
    {
        foreach (['₹' => 'INR', 'Rs' => 'INR', '£' => 'GBP', '€' => 'EUR', '$' => 'USD'] as $sign => $currency) {
            if (str_contains($price, $sign)) {
                return $currency;
            }
        }

        return in_array($channel->kind, MarketplaceCatalog::bySignIn(), true) ? 'USD' : 'INR';
    }

    /** What this channel may be offered, by the SKU in lower case. @return array<string, int> */
    private function offered(Channel $channel): array
    {
        $stock = [];
        foreach (Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->with('parts')->lazyById(500) as $item) {
            $stock[mb_strtolower($item->sku)] = $item->available();
        }
        // A listing with its own SKU follows the product it is linked to.
        foreach ($channel->listings()->live()->whereNotNull('item_id')->with('item.parts')->get() as $listing) {
            $stock[mb_strtolower($listing->sku)] = $listing->item->available();
        }

        return $stock;
    }

    /** The Excel file, or null when it is a text file. */
    private function excel(string $path): ?XlsxFile
    {
        $first = (string) file_get_contents($path, length: 8);
        if (XlsxFile::isOld($first)) {
            throw ValidationException::withMessages(['file' => 'This is an old Excel file (.xls), or one with a password. In Excel choose File → Save as → Excel Workbook (.xlsx), without a password, and upload that file.']);
        }

        return XlsxFile::is($first) ? $this->reading(static fn (): XlsxFile => new XlsxFile($path)) : null;
    }

    /** What is wrong with the file is said under the file. */
    private function reading(callable $work): mixed
    {
        try {
            return $work();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
    }

    /**
     * The first sheet that has the columns we need: many of these files begin with a sheet of instructions.
     *
     * @return array{0: string, 1: array<int, array<int, string>>, 2: int, 3: array<string, int>} part of the file, its rows by number (only these columns), row of the names, columns
     */
    private function sheet(XlsxFile $file, array $names, array $needed): array
    {
        foreach (array_keys($file->sheets()) as $part) {
            $top = [];
            foreach ($file->rows($part) as $n => $row) {
                $top[$n] = $row;
                if (count($top) === self::TOP) {
                    break;
                }
            }
            if (! $found = $this->find($top, $names, $needed)) {
                continue;
            }
            [$head, $at] = $found;
            $rows = [];
            foreach ($file->rows($part) as $n => $row) {
                $row = $n > $head ? array_intersect_key($row, array_flip($at)) : [];
                if ($row !== []) {
                    $rows[$n] = $row;
                    $this->notTooMany(count($rows));
                }
            }

            return [$part, $rows, $head, $at];
        }
        $this->missing($needed);
    }

    private function notTooMany(int $rows): void
    {
        if ($rows > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'This file has more than '.number_format(self::MAX_ROWS).' rows. Split it and upload the parts.']);
        }
    }

    /** @return array{0: list<list<string>>, 1: string} rows and the separator the file uses */
    private function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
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
            $this->notTooMany(count($rows));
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
        return $this->find($rows, $names, $needed) ?? $this->missing($needed);
    }

    /** @return array{0: int, 1: array<string, int>}|null */
    private function find(array $rows, array $names, array $needed): ?array
    {
        $clean = static fn (string $cell): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($cell)));
        foreach (array_slice($rows, 0, self::TOP, true) as $i => $row) {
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

        return null;
    }

    /** @param list<string> $needed */
    private function missing(array $needed): never
    {
        $words = ['sku' => 'SKU', 'stock' => 'stock', 'price' => 'price', 'id' => 'order number', 'quantity' => 'quantity'];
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
