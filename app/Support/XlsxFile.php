<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Generator;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * An Excel file (.xlsx, .xlsm) that somebody uploaded: reads its cells as text, and can set numbers in one column.
 * Everything else in the file stays byte for byte as it was, so a marketplace takes its own sheet back.
 *
 * The file is untrusted. It is read as a stream, nothing is unpacked to the disk, parts that are far too large are
 * refused, and so is every part with a DOCTYPE. The messages of its exceptions are written for the person who uploaded it.
 */
final class XlsxFile
{
    private const MAX_PART = 150_000_000;

    private const MAX_PARTS = 3000;

    private ZipArchive $zip;

    /** @var list<string>|null */
    private ?array $words = null;

    /** @var array<int, bool>|null style => shows a date */
    private ?array $dates = null;

    private bool $from1904 = false;

    /** Whether these are the first bytes of an Excel file from 2007 or later. */
    public static function is(string $bytes): bool
    {
        return str_starts_with($bytes, "PK\x03\x04");
    }

    /** An .xls from before 2007, or a newer one with a password. */
    public static function isOld(string $bytes): bool
    {
        return str_starts_with($bytes, "\xD0\xCF\x11\xE0");
    }

    public function __construct(private readonly string $path)
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($path) !== true || $this->zip->numFiles > self::MAX_PARTS || $this->zip->locateName('xl/workbook.xml') === false) {
            throw new RuntimeException('This file could not be opened as an Excel sheet. Open it in Excel, save it again as .xlsx, and upload that file.');
        }
    }

    /** .xlsm: it has to keep that name, or Excel does not open it. */
    public function hasMacros(): bool
    {
        return $this->zip->locateName('xl/vbaProject.bin') !== false;
    }

    /** The sheets people can see, in their order. @return array<string, string> part of the file => name */
    public function sheets(): array
    {
        $targets = [];
        foreach ($this->elements('xl/_rels/workbook.xml.rels', 'Relationship') as $x) {
            $target = (string) $x->getAttribute('Target');
            $targets[(string) $x->getAttribute('Id')] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        }
        $sheets = [];
        foreach ($this->elements('xl/workbook.xml', 'sheet', 'workbookPr') as $x) {
            if ($x->localName === 'workbookPr') {
                $this->from1904 = in_array($x->getAttribute('date1904'), ['1', 'true'], true);
                continue;
            }
            $part = $targets[(string) $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')] ?? $targets[(string) $x->getAttribute('r:id')] ?? null;
            if ($part !== null && str_contains($part, 'worksheets/') && in_array($x->getAttribute('state'), [null, '', 'visible'], true)) {
                $sheets[$part] = (string) $x->getAttribute('name');
            }
        }

        return $sheets;
    }

    /**
     * The rows of a sheet that have something in them. Row numbers and columns are those of the file, columns from 0.
     *
     * @return Generator<int, array<int, string>>
     */
    public function rows(string $part): Generator
    {
        $this->words ??= $this->words();
        $this->dates ??= $this->dates();
        $x = $this->open($part);
        [$row, $column, $cells, $type, $style, $text, $in] = [0, -1, [], '', 0, '', false];
        while ($this->next($x)) {
            if ($x->nodeType === XMLReader::ELEMENT) {
                switch ($x->localName) {
                    case 'row':
                        $row = (int) ($x->getAttribute('r') ?: $row + 1);
                        [$column, $cells] = [-1, []];
                        break;
                    case 'c':
                        $column = $x->getAttribute('r') ? self::column((string) $x->getAttribute('r')) : $column + 1;
                        [$type, $style, $text] = [(string) $x->getAttribute('t'), (int) $x->getAttribute('s'), ''];
                        break;
                    case 'v':
                    case 't':
                        $in = ! $x->isEmptyElement;
                        break;
                }
            } elseif ($in && in_array($x->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::WHITESPACE], true)) {
                $text .= $x->value;
            } elseif ($x->nodeType === XMLReader::END_ELEMENT) {
                switch ($x->localName) {
                    case 'v':
                    case 't':
                        $in = false;
                        break;
                    case 'c':
                        $value = $this->value($type, $style, $text);
                        if ($value !== '') {
                            $cells[$column] = $value;
                        }
                        break;
                    case 'row':
                        if ($cells !== []) {
                            yield $row => $cells;
                        }
                        break;
                    case 'sheetData':
                        break 2;
                }
            }
        }
        $x->close();
    }

    /**
     * Puts numbers into one column. @param array<int, int> $numbers row number => number
     *
     * @return string the whole file with only these cells changed
     */
    public function withNumbers(string $part, int $column, array $numbers): string
    {
        $in = $this->zip->getStream($part) ?: throw new RuntimeException('This sheet could not be read.');
        $copy = tempnam(sys_get_temp_dir(), 'xlsx');
        $sheet = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $out = fopen($sheet, 'wb');
            $this->rewrite($in, $out, self::letters($column), $column, $numbers);
            fclose($in);
            fclose($out);
            copy($this->path, $copy);
            $zip = new ZipArchive;
            if ($zip->open($copy) !== true || ! $zip->addFile($sheet, $part) || ! $zip->close()) {
                throw new RuntimeException('The sheet could not be written. Try again.');
            }

            return (string) file_get_contents($copy);
        } finally {
            @unlink($copy);
            @unlink($sheet);
        }
    }

    // -------------------------------------------------------------------------------------------

    /** Copies the sheet row by row, so its size does not matter. @param resource $in @param resource $out */
    private function rewrite($in, $out, string $letters, int $column, array $numbers): void
    {
        $buffer = (string) fread($in, 65536);
        // Some programs write <x:row> instead of <row>.
        $p = preg_match('/<(\w+:)?worksheet\b/', $buffer, $m) === 1 ? ($m[1] ?? '') : '';
        $row = 0;
        $more = static function () use ($in, &$buffer): bool {
            $next = feof($in) ? '' : (string) fread($in, 262144);
            $buffer .= $next;

            return $next !== '';
        };
        while (true) {
            if (preg_match('/<'.$p.'row\b([^>]*)>/', $buffer, $m, PREG_OFFSET_CAPTURE) !== 1) {
                if (strlen($buffer) > 16384) {
                    // All but the end, where the next row may have begun.
                    fwrite($out, substr($buffer, 0, -8192));
                    $buffer = substr($buffer, -8192);
                }
                if ($more()) {
                    continue;
                }
                fwrite($out, $buffer);

                return;
            }
            $start = $m[0][1] + strlen($m[0][0]);
            $attributes = $m[1][0];
            $row = preg_match('/\br="(\d+)"/', $attributes, $r) === 1 ? (int) $r[1] : $row + 1;
            fwrite($out, substr($buffer, 0, $start));
            $buffer = substr($buffer, $start);
            if (str_ends_with(rtrim($attributes), '/')) {
                continue; // An empty row.
            }
            while (($end = strpos($buffer, '</'.$p.'row>')) === false) {
                $more() ?: throw new RuntimeException('This sheet is damaged. Open it in Excel, save it again, and upload that file.');
            }
            $cells = substr($buffer, 0, $end);
            fwrite($out, isset($numbers[$row]) ? $this->put($cells, $p, $letters.$row, $column, $numbers[$row]) : $cells);
            $buffer = substr($buffer, $end);
        }
    }

    /** One row with its cell set. The look of the cell stays. */
    private function put(string $cells, string $p, string $name, int $column, int $number): string
    {
        $at = -1;
        $before = null;
        preg_match_all('~<'.$p.'c\b([^>]*?)(?:/>|>(.*?)</'.$p.'c>)~s', $cells, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($found as $c) {
            $at = preg_match('/\br="([A-Z]+)\d+"/', $c[1][0], $r) === 1 ? self::column($r[1]) : $at + 1;
            if ($at === $column) {
                if (preg_match('~<'.$p.'f\b~', $c[2][0] ?? '') === 1) {
                    throw new RuntimeException('The stock column of this sheet has formulas. In Excel, copy the column and paste it as values, then upload it again.');
                }
                $keep = preg_replace('/\st="[^"]*"/', '', $c[1][0]);

                return substr_replace($cells, '<'.$p.'c'.$keep.'><'.$p.'v>'.$number.'</'.$p.'v></'.$p.'c>', $c[0][1], strlen($c[0][0]));
            }
            if ($at > $column) {
                $before = $c[0][1];
                break;
            }
        }

        return substr_replace($cells, '<'.$p.'c r="'.$name.'"><'.$p.'v>'.$number.'</'.$p.'v></'.$p.'c>', $before ?? strlen($cells), 0);
    }

    private function value(string $type, int $style, string $text): string
    {
        return match ($type) {
            's' => trim($this->words[(int) $text] ?? ''),
            'inlineStr', 'str' => trim($text),
            'b' => $text === '1' ? 'TRUE' : 'FALSE',
            'e' => '',
            default => is_numeric($text) ? $this->number((float) $text, trim($text), $style) : trim($text),
        };
    }

    private function number(float $value, string $text, int $style): string
    {
        if (($this->dates[$style] ?? false) && $value >= 1 && $value < 2958466) {
            $seconds = (int) round(($value - floor($value)) * 86400);

            return CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addDays((int) floor($value) + ($this->from1904 ? 1462 : 0))->addSeconds($seconds)->format($seconds === 0 ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
        // Long numbers, such as a SKU that is a barcode, are stored as 8.90123456789E+12.
        return $value === floor($value) && abs($value) < 1e15 ? sprintf('%.0f', $value) : $text;
    }

    /** The texts of the file: cells only have their number. @return list<string> */
    private function words(): array
    {
        if ($this->zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $x = $this->open('xl/sharedStrings.xml');
        $words = [];
        [$text, $in, $spoken] = ['', false, false];
        while ($this->next($x)) {
            if ($x->nodeType === XMLReader::ELEMENT) {
                if ($x->localName === 'si') {
                    $text = '';
                    $x->isEmptyElement ? $words[] = '' : null;
                }
                $spoken = $x->localName === 'rPh' ? ! $x->isEmptyElement : $spoken; // how it is spoken, in Japanese
                $in = $x->localName === 't' && ! $spoken && ! $x->isEmptyElement;
            } elseif ($in && in_array($x->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::WHITESPACE], true)) {
                $text .= $x->value;
            } elseif ($x->nodeType === XMLReader::END_ELEMENT) {
                $in = false;
                $spoken = $spoken && $x->localName !== 'rPh';
                $x->localName === 'si' ? $words[] = $text : null;
            }
        }
        $x->close();

        return $words;
    }

    /** Dates are stored as numbers; only the look of the cell says that it is a date. @return array<int, bool> */
    private function dates(): array
    {
        if ($this->zip->locateName('xl/styles.xml') === false) {
            return [];
        }
        $own = $styles = [];
        $x = $this->open('xl/styles.xml');
        $cells = false;
        while ($this->next($x)) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'numFmt') {
                // Without the words in quotes and the colours in brackets, a format with y, m, d or h shows a date.
                $own[(int) $x->getAttribute('numFmtId')] = preg_match('/[ymdh]/i', (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $x->getAttribute('formatCode'))) === 1;
            } elseif ($x->localName === 'cellXfs') {
                $cells = $x->nodeType === XMLReader::ELEMENT;
            } elseif ($cells && $x->nodeType === XMLReader::ELEMENT && $x->localName === 'xf') {
                $id = (int) $x->getAttribute('numFmtId');
                $styles[] = $own[$id] ?? (($id >= 14 && $id <= 22) || ($id >= 27 && $id <= 36) || ($id >= 45 && $id <= 47) || ($id >= 50 && $id <= 58));
            }
        }
        $x->close();

        return $styles;
    }

    /** @return Generator<XMLReader> standing at each element with one of these names */
    private function elements(string $part, string ...$names): Generator
    {
        $x = $this->open($part);
        while ($this->next($x)) {
            if ($x->nodeType === XMLReader::ELEMENT && in_array($x->localName, $names, true)) {
                yield $x;
            }
        }
        $x->close();
    }

    private function open(string $part): XMLReader
    {
        $stat = $this->zip->statName($part);
        if ($stat === false) {
            throw new RuntimeException('Part of this Excel file is missing. Open it in Excel, save it again, and upload that file.');
        }
        if ($stat['size'] > self::MAX_PART) {
            throw new RuntimeException('This sheet is too large to read. Split it, or save it as CSV.');
        }
        $x = new XMLReader;
        if (! @$x->open('zip://'.$this->path.'#'.$part, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('This sheet could not be read. Open it in Excel, save it again, and upload that file.');
        }

        return $x;
    }

    private function next(XMLReader $x): bool
    {
        $more = @$x->read();
        if ($more && $x->nodeType === XMLReader::DOC_TYPE) {
            throw new RuntimeException('This is not a sheet Excel made. Open it in Excel, save it again, and upload that file.');
        }

        return $more;
    }

    /** "C7" or "C" is 2. */
    private static function column(string $name): int
    {
        $n = 0;
        for ($i = 0; $i < strlen($name) && ctype_alpha($name[$i]); $i++) {
            $n = $n * 26 + ord(strtoupper($name[$i])) - 64;
        }

        return $n - 1;
    }

    /** 2 is "C". */
    private static function letters(int $column): string
    {
        $name = '';
        for ($n = $column + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }
}
