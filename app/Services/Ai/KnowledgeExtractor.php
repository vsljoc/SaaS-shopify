<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class KnowledgeExtractor
{
    public function __construct(private OkfDocument $okf) {}

    /** File types people can upload. "markdown" and "md" are the same thing. */
    public const UPLOADS = ['txt', 'md', 'markdown', 'pdf', 'docx', 'csv'];

    /** Word stores its text compressed; this bounds what one document may unpack to. */
    private const MAX_XML = 20971520;

    /** Rejects a file whose content does not match its name. */
    public static function check(string $format, string $bytes): void
    {
        $message = match (true) {
            ! in_array($format, self::UPLOADS, true) => 'Supported files: text (.txt), Markdown (.md), Word (.docx), CSV (.csv) and text-based PDF.',
            $format === 'pdf' && ! str_starts_with($bytes, '%PDF-') => 'This file is not a PDF.',
            $format === 'docx' && ! str_starts_with($bytes, "PK\x03\x04") => 'This file is not a Word document. Save it as .docx first.',
            default => null,
        };
        if ($message !== null) {
            throw ValidationException::withMessages(['file' => $message]);
        }
    }

    /** Paragraphs, headings, lists and tables of a .docx, in reading order. */
    private function word(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx-');
        $zip = new \ZipArchive;
        $xml = false;
        try {
            file_put_contents($path, $bytes);
            if ($zip->open($path, \ZipArchive::RDONLY) === true) {
                $size = $zip->statName('word/document.xml')['size'] ?? 0;
                $xml = $size > 0 && $size <= self::MAX_XML ? $zip->getFromName('word/document.xml', self::MAX_XML) : false;
                $zip->close();
            }
        } finally {
            @unlink($path);
        }
        $dom = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        // A document type is never needed here and is how XML attacks start.
        $ok = is_string($xml) && ! str_contains(substr($xml, 0, 4096), '<!DOCTYPE') && $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if (! $ok) {
            throw ValidationException::withMessages(['file' => 'This Word document could not be read. Open it, save it again as .docx, or paste its text.']);
        }
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $lines = [];
        foreach ($xpath->query('//w:body//w:p[not(ancestor::w:tbl)] | //w:body//w:tr') as $node) {
            if ($node->localName === 'tr') {
                $cells = [];
                foreach ($xpath->query('./w:tc', $node) as $cell) {
                    $cells[] = trim(implode(' ', array_map(fn ($p) => $this->paragraph($xpath, $p), iterator_to_array($xpath->query('.//w:p', $cell)))));
                }
                $lines[] = implode(' | ', array_filter($cells, 'strlen'));

                continue;
            }
            $text = trim($this->paragraph($xpath, $node));
            $style = (string) $xpath->evaluate('string(./w:pPr/w:pStyle/@w:val)', $node);
            $list = $xpath->query('./w:pPr/w:numPr', $node)->length > 0;
            $lines[] = $text === '' ? '' : (preg_match('/\A(heading|title)/i', $style) ? "\n## " : ($list ? '- ' : '')).$text;
        }

        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)) ?? '');
    }

    private function paragraph(\DOMXPath $xpath, \DOMNode $p): string
    {
        $out = '';
        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $p) as $node) {
            $out .= match ($node->localName) {
                't' => $node->textContent, 'tab' => ' ', default => "\n"
            };
        }

        return $out;
    }

    /** Each row becomes "Column: value" lines, so the AI knows what a number means. */
    private function csv(string $bytes): string
    {
        $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'); // Excel's usual CSV encoding.
        }
        $first = strtok($bytes, "\n") ?: '';
        $counts = array_map(fn ($d) => substr_count($first, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $bytes);
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, null, array_key_first($counts), '"', '')) !== false) {
            if (array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                $rows[] = array_map(fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), $row);
            }
        }
        fclose($handle);
        $names = array_shift($rows) ?? [];
        if (! $rows) {
            return implode(', ', $names);
        }

        return implode("\n\n", array_map(function ($row) use ($names) {
            $lines = [];
            foreach ($row as $i => $value) {
                if ($value !== '') {
                    $lines[] = (($names[$i] ?? '') !== '' ? $names[$i].': ' : '').$value;
                }
            }

            return implode("\n", $lines);
        }, $rows));
    }

    public function extract(string $format, string $bytes): array
    {
        if ($format === 'docx') {
            $bytes = $this->word($bytes);
        } elseif ($format === 'csv') {
            $bytes = $this->csv($bytes);
        }
        if ($format === 'pdf') {
            $process = new Process([PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'allow_url_fopen=0', base_path('scripts/extract-knowledge-pdf.php')], base_path(), ['APP_KEY' => false, 'OPENAI_API_KEY' => false, 'ANTHROPIC_API_KEY' => false]);
            $process->setInput($bytes);
            $process->setTimeout(15);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw ValidationException::withMessages(['file' => 'PDF extraction timed out. Upload a smaller text-based PDF.']);
            }
            if (! $process->isSuccessful()) {
                throw ValidationException::withMessages(['file' => 'This PDF could not be extracted. Use an unprotected text-based PDF up to 100 pages, or paste its text. Scanned images require OCR and are not supported yet.']);
            }
            $bytes = $process->getOutput();
        }

        return $this->okf->extract($bytes);
    }
}
