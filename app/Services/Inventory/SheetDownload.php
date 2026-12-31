<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One table as a file to download: Excel (?as=xlsx) or CSV. */
final class SheetDownload
{
    public const TYPES = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12', 'csv' => 'text/csv; charset=UTF-8',
    ];

    /**
     * @param  list<string>  $head
     * @param  callable(): iterable<list<string|int|float|null>>  $rows
     */
    public static function table(Request $r, string $name, array $head, callable $rows): StreamedResponse
    {
        $as = $r->validate(['as' => ['nullable', Rule::in(['xlsx', 'csv'])]])['as'] ?? 'csv';

        return self::answer($name, $as, static function () use ($as, $name, $head, $rows): void {
            if ($as === 'xlsx') {
                $path = XlsxWriter::write(Str::headline($name), $head, $rows());
                try {
                    readfile($path);
                } finally {
                    @unlink($path);
                }

                return;
            }
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, $head, ',', '"', '');
            foreach ($rows() as $row) {
                fputcsv($out, array_map(static fn (string|int|float|null $cell) => is_string($cell) ? StockFiles::safe($cell) : $cell, $row), ',', '"', '');
            }
            fclose($out);
        });
    }

    /** @param callable(): void $write */
    public static function answer(string $name, string $type, callable $write): StreamedResponse
    {
        return response()->streamDownload($write, Str::slug($name).'-'.Days::today()->format('Y-m-d').'.'.$type, ['Content-Type' => self::TYPES[$type], 'Cache-Control' => 'no-store']);
    }
}
