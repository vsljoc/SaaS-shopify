<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Writes one table as an Excel file: names of the columns in bold and always in view, numbers as numbers, everything
 * else as text. Text is never run as a formula, whatever it begins with.
 */
final class XlsxWriter
{
    private const MOST_WIDE = 60;

    /**
     * @param  list<string>  $head
     * @param  iterable<list<string|int|float|null>>  $rows
     * @return string path of a temporary file; the caller deletes it
     */
    public static function write(string $sheet, array $head, iterable $rows): string
    {
        $body = tempnam(sys_get_temp_dir(), 'xlsx');
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $wide = array_map(mb_strlen(...), $head);
            $out = fopen($body.'.rows', 'w+b');
            fwrite($out, self::row(1, $head, true));
            $n = 1;
            foreach ($rows as $row) {
                fwrite($out, self::row(++$n, $row, false));
                foreach (array_values($row) as $i => $value) {
                    $wide[$i] = max($wide[$i] ?? 0, mb_strlen((string) $value));
                }
            }
            rewind($out);
            $in = fopen($body, 'wb');
            fwrite($in, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
            foreach ($wide as $i => $letters) {
                fwrite($in, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.min(self::MOST_WIDE, max(8, $letters + 2)).'" customWidth="1"/>');
            }
            fwrite($in, '</cols><sheetData>');
            stream_copy_to_stream($out, $in);
            fwrite($in, '</sheetData></worksheet>');
            fclose($in);
            fclose($out);
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The Excel file could not be written.');
            }
            foreach (self::frame($sheet) as $name => $xml) {
                $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml);
            }
            $zip->addFile($body, 'xl/worksheets/sheet1.xml');
            $zip->close() ?: throw new RuntimeException('The Excel file could not be written.');

            return $path;
        } finally {
            @unlink($body);
            @unlink($body.'.rows');
        }
    }

    private static function row(int $n, array $cells, bool $bold): string
    {
        $xml = '<row r="'.$n.'">';
        $style = $bold ? ' s="1"' : '';
        foreach (array_values($cells) as $i => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $name = ($i >= 26 ? chr(64 + intdiv($i, 26)) : '').chr(65 + $i % 26).$n;
            $xml .= is_int($value) || is_float($value) ? '<c r="'.$name.'"'.$style.'><v>'.$value.'</v></c>'
                : '<c r="'.$name.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.self::text($value).'</t></is></c>';
        }

        return $xml.'</row>';
    }

    /** Signs that XML does not allow would make Excel refuse the whole file. */
    private static function text(string $value): string
    {
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_substr(mb_scrub($value, 'UTF-8'), 0, 32000)), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array<string, string> */
    private static function frame(string $sheet): array
    {
        $types = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $name = self::text(mb_substr(trim(str_replace(['\\', '/', '?', '*', '[', ']', ':', "'"], ' ', $sheet)) ?: 'Sheet', 0, 31));

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="'.$types.'sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.$types.'worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="'.$types.'styles+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="'.$rel.'"><sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>',
        ];
    }
}
