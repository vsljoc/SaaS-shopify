<?php

declare(strict_types=1);

namespace App\Services\Ai;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/** The readable text of an HTML page: headings, paragraphs, lists and tables, without menus, scripts and forms. */
final class HtmlText
{
    private const SKIP = ['script', 'style', 'noscript', 'template', 'svg', 'iframe', 'object', 'canvas', 'nav', 'footer', 'form', 'button', 'select', 'textarea', 'head', 'dialog'];

    private const BLOCK = ['p', 'div', 'section', 'article', 'main', 'header', 'aside', 'ul', 'ol', 'dl', 'dt', 'dd', 'table', 'tr', 'blockquote', 'pre', 'figure', 'figcaption', 'address', 'details', 'summary', 'hr', 'br'];

    /** @return array{title: string, text: string} */
    public function extract(string $html, string $contentType = ''): array
    {
        $html = $this->utf8($html, $contentType);
        // The text is UTF-8 from here on; an old charset in the page would make the parser convert it a second time.
        $html = preg_replace('/(<meta[^>]+charset=["\']?)[\w\-]+/i', '$1utf-8', $html) ?? $html;
        $dom = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        // The declaration tells the old HTML parser the bytes are UTF-8. No network, no external entities.
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $title = trim(preg_replace('/\s+/u', ' ', $dom->getElementsByTagName('title')->item(0)?->textContent ?? '') ?? '');
        $root = $dom->getElementsByTagName('main')->item(0) ?? $dom->getElementsByTagName('body')->item(0);
        $text = $root ? $this->clean($this->walk($root)) : '';
        if ($root?->nodeName === 'main' && mb_strlen($text) < 200 && ($body = $dom->getElementsByTagName('body')->item(0))) {
            $text = $this->clean($this->walk($body)); // An almost empty <main>: the text is elsewhere.
        }

        return ['title' => mb_substr($title, 0, 150), 'text' => $text];
    }

    private function walk(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/\s+/u', ' ', $node->textContent) ?? '';
        }
        if (! $node instanceof DOMElement) {
            return '';
        }
        $name = strtolower($node->nodeName);
        if (in_array($name, self::SKIP, true) || $node->hasAttribute('hidden') || $node->getAttribute('aria-hidden') === 'true') {
            return '';
        }
        $inside = '';
        foreach ($node->childNodes as $child) {
            $inside .= $this->walk($child);
        }

        return match (true) {
            preg_match('/\Ah[1-6]\z/', $name) === 1 => "\n\n## ".trim($inside)."\n",
            $name === 'li' => "\n- ".trim($inside),
            $name === 'td' || $name === 'th' => trim($inside).' | ',
            in_array($name, self::BLOCK, true) => "\n".$inside."\n",
            default => $inside,
        };
    }

    private function clean(string $text): string
    {
        $text = preg_replace(['/[\x00-\x08\x0B\x0E-\x1F\x{200B}\x{FEFF}]/u', '/[ \t\x{00A0}]+/u', '/ ?\n ?/u', '/ \|(?=\n|\z)/u', '/^(## |- )?$/mu', '/\n{3,}/u'], ['', ' ', "\n", '', '', "\n\n"], $text) ?? '';

        return trim($text);
    }

    private function utf8(string $html, string $contentType): string
    {
        $charset = preg_match('/charset=["\']?([\w\-]+)/i', $contentType, $m) || preg_match('/<meta[^>]+charset=["\']?([\w\-]+)/i', substr($html, 0, 4096), $m) ? strtoupper($m[1]) : 'UTF-8';
        if ($charset !== 'UTF-8' && ! mb_check_encoding($html, 'UTF-8')) {
            try {
                return mb_convert_encoding($html, 'UTF-8', $charset);
            } catch (\ValueError) {
                return mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
            }
        }

        return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
    }
}
