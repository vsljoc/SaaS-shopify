<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\HtmlText;
use App\Services\Ai\KnowledgeExtractor;
use App\Services\Ai\KnowledgeMatch;
use App\Services\Ai\OkfDocument;
use App\Services\Ai\WidgetLook;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Reading web pages, Word files and spreadsheets, and the colours of a chat window. No database. */
class KnowledgeTextTest extends TestCase
{
    private function word(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx-test-');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $body);
        $zip->close();

        return tap(file_get_contents($path), fn () => unlink($path));
    }

    public function test_a_web_page_becomes_readable_text_without_menus_and_scripts(): void
    {
        $page = (new HtmlText)->extract('<!doctype html><html><head><title> Lake  Hotel </title><style>p{}</style></head><body><nav><a>Home</a></nav>
            <main><h1>Rooms</h1><p>Check-in starts at <b>2 pm</b>.</p><script>alert("x")</script><ul><li>Lake view</li><li>Garden</li></ul>
            <table><tr><th>Room</th><th>Price</th></tr><tr><td>Double</td><td>₹4,000</td></tr></table><p hidden>Secret</p></main><footer>© 2026</footer></body></html>');
        $this->assertSame('Lake Hotel', $page['title']);
        $this->assertStringContainsString("## Rooms\n", $page['text']);
        $this->assertStringContainsString('Check-in starts at 2 pm.', $page['text']);
        $this->assertStringContainsString("- Lake view\n- Garden", $page['text']);
        $this->assertStringContainsString("Room | Price\n", $page['text']);
        $this->assertStringContainsString('Double | ₹4,000', $page['text']);
        foreach (['alert', 'Home', '©', 'Secret', 'p{}'] as $gone) {
            $this->assertStringNotContainsString($gone, $page['text']);
        }
    }

    public function test_old_encodings_are_read_correctly(): void
    {
        $html = '<html><head><meta charset="windows-1252"></head><body><p>'.mb_convert_encoding('Café – crème brûlée', 'Windows-1252', 'UTF-8').'</p></body></html>';
        $this->assertSame('Café – crème brûlée', (new HtmlText)->extract($html)['text']);
        $this->assertSame('नमस्ते दुनिया', (new HtmlText)->extract('<p>नमस्ते दुनिया</p>')['text']);
    }

    public function test_word_documents_keep_headings_lists_and_tables(): void
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $xml = '<?xml version="1.0"?><w:document '.$w.'><w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>House rules</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t xml:space="preserve">No smoking </w:t></w:r><w:r><w:t>inside.</w:t></w:r></w:p><w:p><w:pPr><w:numPr/></w:pPr><w:r><w:t>Quiet after 10 pm</w:t></w:r></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Pool</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>7 am to 9 pm</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>';
        $body = (new KnowledgeExtractor(new OkfDocument))->extract('docx', $this->word($xml))['body'];
        $this->assertSame("## House rules\nNo smoking inside.\n- Quiet after 10 pm\nPool | 7 am to 9 pm", $body);

        foreach ([$this->word('<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><w:document '.$w.'><w:body><w:p><w:r><w:t>&a;</w:t></w:r></w:p></w:body></w:document>'), $this->word('not xml'), "PK\x03\x04broken"] as $bad) {
            try {
                (new KnowledgeExtractor(new OkfDocument))->extract('docx', $bad);
                $this->fail('A broken or dangerous Word file was accepted.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_csv_rows_name_their_columns(): void
    {
        $read = fn (string $csv) => (new KnowledgeExtractor(new OkfDocument))->extract('csv', $csv)['body'];
        $this->assertSame("Room: Double\nPrice: 4,000\n\nRoom: Suite", $read("\xEF\xBB\xBFRoom,Price\r\nDouble,\"4,000\"\r\n\r\nSuite,\r\n"));
        $this->assertSame("Name: Café\nCity: Paris", $read(mb_convert_encoding("Name;City\nCafé;Paris", 'Windows-1252', 'UTF-8')));
    }

    public function test_files_must_match_their_name(): void
    {
        foreach ([['exe', 'x'], ['pdf', 'hello'], ['docx', 'hello']] as [$format, $bytes]) {
            try {
                KnowledgeExtractor::check($format, $bytes);
                $this->fail($format.' was accepted.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        KnowledgeExtractor::check('csv', 'a,b');
    }

    public function test_search_words_keep_indian_scripts_whole(): void
    {
        $this->assertSame(['चेक', 'इन', 'कितने', 'बजे'], KnowledgeMatch::words('चेक-इन कितने बजे?'));
        $this->assertSame(['check', 'time'], KnowledgeMatch::words('What is the check-in time?'));
    }

    public function test_every_colour_stays_readable(): void
    {
        $light = function (string $hex): float {
            [$r, $g, $b] = array_map(fn ($c) => ($c = hexdec($c) / 255) <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, str_split(substr($hex, 1), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        $ratio = fn ($a, $b) => (max($light($a), $light($b)) + 0.05) / (min($light($a), $light($b)) + 0.05);
        foreach (['#ffffff', '#ffd400', '#ff0000', '#00ff00', '#0000ff', '#808080', '#767676', '#000000', '#075b50', '#e4b240', '#ff69b4'] as $accent) {
            $c = WidgetLook::colours((object) ['theme' => 'teal', 'accent' => $accent]);
            $this->assertSame($accent, $c['accent']);
            $this->assertGreaterThanOrEqual(3.6, $ratio($c['accent'], $c['on']), $accent.' button text');
            $this->assertGreaterThanOrEqual(4.5, $ratio($c['text'], '#ffffff'), $accent.' as text');
        }
        $this->assertSame('#174c94', WidgetLook::colours((object) ['theme' => 'blue', 'accent' => 'url(x)'])['accent']);
    }
}
