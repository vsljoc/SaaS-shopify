<?php

declare(strict_types=1);

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Sanitises owner-written rich text to a small allowlist so it can be printed with {!! !!}:
 * paragraphs, line breaks, bold, italic, links, lists and two heading levels. Scripts, styles,
 * event handlers, iframes and unknown URL schemes are removed.
 */
final class RichText
{
    private static ?HTMLPurifier $purifier = null;

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return trim(self::purifier()->purify($html));
    }

    /** Plain text with line breaks becomes paragraphs (used when converting old content). */
    public static function fromPlain(string $text): string
    {
        $paragraphs = preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $text))) ?: [];

        return implode('', array_map(
            static fn (string $p) => '<p>'.nl2br(e(trim($p)), false).'</p>',
            array_filter($paragraphs, static fn (string $p) => trim($p) !== ''),
        ));
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p,br,strong,b,em,i,a[href|title],ul,ol,li,h2,h3,blockquote');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.Nofollow', true);
            $config->set('AutoFormat.RemoveEmpty', true);
            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
