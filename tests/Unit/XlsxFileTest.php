<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\XlsxFile;
use App\Support\XlsxWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/** Excel files go in and out; what we do not change stays byte for byte. */
final class XlsxFileTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    /** @param array<string, string> $parts @param array<string, string> $sheets name => xml */
    private function make(array $sheets, array $parts = [], string $attributes = ''): string
    {
        $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $list = $rels = '';
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach (array_keys($sheets) as $i => $name) {
            $list .= '<sheet name="'.$name.'" sheetId="'.($i + 1).'"'.($name === 'Secret' ? ' state="hidden"' : '').' r:id="rId'.($i + 1).'"/>';
            $rels .= '<Relationship Id="rId'.($i + 1).'" Type="x" Target="worksheets/sheet'.($i + 1).'.xml"/>';
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $sheets[$name]);
        }
        $zip->addFromString('xl/workbook.xml', '<workbook '.$main.' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr '.$attributes.'/><sheets>'.$list.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();

        return $path;
    }

    private function sheet(string $rows): string
    {
        return '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:F9"/><sheetData>'.$rows.'</sheetData><autoFilter ref="A1:F9"/></worksheet>';
    }

    public function test_what_we_write_can_be_read(): void
    {
        $this->files[] = $path = XlsxWriter::write('To order: 1/2', ['SKU', 'Product', 'Pieces', 'Cost'], [['A-1', "Mug & \"cup\" <blue>\x07", 12, 120.5], ['007', '=1+1', 0, null], ['Ä', "two\nlines", -3, 0.1]]);
        $file = new XlsxFile($path);
        $this->assertSame(['xl/worksheets/sheet1.xml' => 'To order  1 2'], $file->sheets());
        $this->assertSame([1 => ['SKU', 'Product', 'Pieces', 'Cost'], 2 => ['A-1', 'Mug & "cup" <blue>', '12', '120.5'], 3 => ['007', '=1+1', '0'], 4 => ['Ä', "two\nlines", '-3', '0.1']], iterator_to_array($file->rows('xl/worksheets/sheet1.xml')));
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertStringNotContainsString('<f>', (string) $zip->getFromName('xl/worksheets/sheet1.xml'), 'Text never becomes a formula.');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertNotFalse(simplexml_load_string((string) $zip->getFromIndex($i)), $zip->getNameIndex($i));
        }
    }

    public function test_all_kinds_of_cells(): void
    {
        $path = $this->make(['Orders' => $this->sheet('<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row><row r="3" hidden="1"><c r="A3" s="1"><v>46391</v></c><c r="B3" s="2"><v>46391.5</v></c><c r="C3"><v>8.901234567892E12</v></c>'
            .'<c r="D3" t="b"><v>1</v></c><c r="E3" t="str"><f>A1&amp;"x"</f><v>made</v></c><c r="F3" t="e"><v>#N/A</v></c><c r="AA3" t="inlineStr"><is><r><t>in</t></r><r><t xml:space="preserve">line </t></r></is></c></row><row><c><v>5</v></c><c/><c s="3"><v>12.50</v></c></row>'), 'Secret' => $this->sheet('')], [
                'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t> SKU </t></si><si><r><t>Or</t></r><r><t>der</t></r><rPh sb="0" eb="1"><t>spoken</t></rPh></si></sst>',
                'xl/styles.xml' => '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="164" formatCode="dd\-mmm\-yy hh:mm"/><numFmt numFmtId="165" formatCode="[Red]0.00&quot; days&quot;"/></numFmts><cellStyleXfs><xf numFmtId="14"/></cellStyleXfs><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/><xf numFmtId="165"/></cellXfs></styleSheet>',
            ]);
        $file = new XlsxFile($path);
        $this->assertSame(['Orders'], array_values($file->sheets()));
        $this->assertSame([1 => [0 => 'SKU', 2 => 'Order'], 3 => [0 => '2027-01-04', 1 => '2027-01-04 12:00:00', 2 => '8901234567892', 3 => 'TRUE', 4 => 'made', 26 => 'inline'], 4 => [0 => '5', 2 => '12.50']], iterator_to_array($file->rows('xl/worksheets/sheet1.xml')));
        // Files from old Macs count their days from 1904.
        $mac = new XlsxFile($this->make(['Orders' => $this->sheet('<row r="1"><c r="A1" s="1"><v>44929</v></c></row>')], ['xl/styles.xml' => '<styleSheet><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>'], 'date1904="1"'));
        $mac->sheets();
        $this->assertSame([1 => ['2027-01-04']], iterator_to_array($mac->rows('xl/worksheets/sheet1.xml')));
    }

    public function test_only_the_stock_cells_change(): void
    {
        $before = '<row r="1" spans="1:3"><c r="A1" t="s"><v>0</v></c><c r="B1" t="inlineStr"><is><t>Stock</t></is></c></row>'."\n"
            .'<row r="2"><c r="A2"><v>1</v></c><c r="B2" s="4" t="s"><v>7</v></c><c r="C2"><f>B2*2</f><v>14</v></c></row><row r="3"/><row r="4"><c r="A4"><v>2</v></c><c r="C4"><v>9</v></c></row>'
            .'<row r="5"><c r="A5"><v>3</v></c><c r="B5" s="4"/></row><row r="6"><c r="A6"><v>4</v></c></row><row r="7"><c r="B7"><v>70</v></c></row>';
        $after = '<row r="1" spans="1:3"><c r="A1" t="s"><v>0</v></c><c r="B1" t="inlineStr"><is><t>Stock</t></is></c></row>'."\n"
            .'<row r="2"><c r="A2"><v>1</v></c><c r="B2" s="4"><v>12</v></c><c r="C2"><f>B2*2</f><v>14</v></c></row><row r="3"/><row r="4"><c r="A4"><v>2</v></c><c r="B4"><v>0</v></c><c r="C4"><v>9</v></c></row>'
            .'<row r="5"><c r="A5"><v>3</v></c><c r="B5" s="4"><v>5</v></c></row><row r="6"><c r="A6"><v>4</v></c><c r="B6"><v>6</v></c></row><row r="7"><c r="B7"><v>70</v></c></row>';
        $path = $this->make(['Stock' => $this->sheet($before)], ['xl/theme/theme1.xml' => '<theme odd="yes"/>']);
        $zip = new ZipArchive;
        foreach (['' => '', 'x:' => 'x:'] as $p) {
            $prefix = static fn (string $xml): string => $p === '' ? $xml : preg_replace('~<(/?)(worksheet|sheetData|dimension|autoFilter|row|c|v|f|is|t)\b~', '<$1x:$2', str_replace('xmlns=', 'xmlns:x=', $xml));
            $file = new XlsxFile($path = $this->make(['Stock' => $prefix($this->sheet($before))], ['xl/theme/theme1.xml' => '<theme odd="yes"/>']));
            file_put_contents($this->files[] = $done = $path.'.new', $file->withNumbers('xl/worksheets/sheet1.xml', 1, [2 => 12, 4 => 0, 5 => 5, 6 => 6]));
            $zip->open($done);
            $this->assertSame($prefix($this->sheet($after)), $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame('<theme odd="yes"/>', $zip->getFromName('xl/theme/theme1.xml'));
            $zip->close();
            $this->assertSame(['1', '12', '14'], iterator_to_array((new XlsxFile($done))->rows('xl/worksheets/sheet1.xml'))[2]);
        }
        $formula = new XlsxFile($this->make(['Stock' => $this->sheet('<row r="2"><c r="B2"><f>SUM(A1:A9)</f><v>7</v></c></row>')]));
        $this->expectExceptionMessage('formulas');
        $formula->withNumbers('xl/worksheets/sheet1.xml', 1, [2 => 1]);
    }

    public function test_a_long_sheet_keeps_every_row(): void
    {
        $rows = '';
        for ($i = 1; $i <= 6000; $i++) {
            $rows .= '<row r="'.$i.'"><c r="A'.$i.'" t="inlineStr"><is><t>SKU-'.$i.' '.str_repeat('x', $i % 90).'</t></is></c><c r="B'.$i.'"><v>1</v></c></row>';
        }
        $file = new XlsxFile($this->make(['Stock' => $this->sheet($rows)]));
        $numbers = array_combine(range(2, 6000), range(2, 6000));
        file_put_contents($this->files[] = $done = tempnam(sys_get_temp_dir(), 'x'), $file->withNumbers('xl/worksheets/sheet1.xml', 1, $numbers));
        $read = iterator_to_array((new XlsxFile($done))->rows('xl/worksheets/sheet1.xml'));
        $this->assertCount(6000, $read);
        $this->assertSame(['1', '2', '3000', '6000'], [$read[1][1], $read[2][1], $read[3000][1], $read[6000][1]]);
    }

    public function test_files_that_are_not_what_they_say_are_refused(): void
    {
        $this->assertTrue(XlsxFile::is("PK\x03\x04rest"));
        $this->assertTrue(XlsxFile::isOld("\xD0\xCF\x11\xE0rest"));
        file_put_contents($this->files[] = $broken = tempnam(sys_get_temp_dir(), 'x'), "PK\x03\x04nothing in it");
        foreach ([fn () => new XlsxFile($broken), fn () => iterator_to_array((new XlsxFile($this->make(['S' => '<!DOCTYPE x [<!ENTITY a SYSTEM "file:///C:/Windows/win.ini">]>'.str_replace('<?xml version="1.0"?>', '', $this->sheet('<row r="1"><c r="A1" t="str"><v>&a;</v></c></row>'))])))->rows('xl/worksheets/sheet1.xml'))] as $open) {
            try {
                $open();
                $this->fail('It was read.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Excel', $e->getMessage());
            }
        }
    }
}
