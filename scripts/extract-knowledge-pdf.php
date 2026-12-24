<?php

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

// Runs in a bounded child process. No app bootstrap, credentials, HTTP or shell evaluation.
require dirname(__DIR__).'/vendor/autoload.php';

try {
    $bytes = stream_get_contents(STDIN, 2097153);
    if (strlen($bytes) > 2097152 || ! str_starts_with($bytes, '%PDF-')) {
        exit(2);
    }
    $config = new Config;
    $config->setDecodeMemoryLimit(16 * 1024 * 1024);
    $document = (new Parser([], $config))->parseContent($bytes);
    $pages = $document->getPages();
    if (count($pages) > 100) {
        exit(3);
    }
    $text = '';
    foreach ($pages as $index => $page) {
        $text .= "\n\n# Page ".($index + 1)."\n\n".$page->getText();
        if (strlen($text) > 250000) {
            exit(4);
        }
    }
    if (trim(preg_replace('/# Page \d+/', '', $text)) === '') {
        exit(5);
    }
    echo $text;
} catch (Throwable) {
    exit(6);
}
