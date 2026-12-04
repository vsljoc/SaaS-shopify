<?php

declare(strict_types=1);

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Sanitises owner-written rich text to an allowlist so it can be printed with {!! !!}:
 * paragraphs, line breaks, bold, italic, underline, strike, links, lists, headings 2–4, quotes and
 * spans, with inline styles limited to colour, highlight, size, alignment and underline/strike
 * (design/notes/STYLE.md §5). Scripts, other styles, event handlers, iframes and unknown URL
 * schemes are removed; sizes outside 10–96px / 0.5–4em are dropped.
 */
final class RichText
{
    private static ?HTMLPurifier $purifier = null;

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return self::limitSizes(trim(self::purifier()->purify($html)));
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

    /** Drops font sizes outside 10–96px / 0.5–4em and text-decoration values other than underline / line-through. */
    private static function limitSizes(string $html): string
    {
        if (! str_contains($html, 'style=')) {
            return $html;
        }

        return (string) preg_replace_callback('/style="([^"]*)"/', static function (array $m): string {
            $rules = [];
            foreach (array_filter(array_map('trim', explode(';', html_entity_decode($m[1])))) as $rule) {
                [$name, $value] = array_map('trim', explode(':', $rule, 2) + [1 => '']);
                $name = strtolower($name);
                if ($name === 'font-size') {
                    if (preg_match('/^(\d+(?:\.\d+)?)px$/', $value, $px) && (float) $px[1] >= 10 && (float) $px[1] <= 96) {
                        $rules[] = 'font-size:'.$value;
                    } elseif (preg_match('/^(\d+(?:\.\d+)?)em$/', $value, $em) && (float) $em[1] >= 0.5 && (float) $em[1] <= 4) {
                        $rules[] = 'font-size:'.$value;
                    }
                } elseif ($name === 'text-decoration') {
                    if (in_array(strtolower($value), ['underline', 'line-through'], true)) {
                        $rules[] = 'text-decoration:'.strtolower($value);
                    }
                } elseif (in_array($name, ['color', 'background-color', 'text-align'], true) && $value !== '') {
                    $rules[] = $name.':'.$value;
                }
            }

            return $rules === [] ? '' : 'style="'.e(implode(';', $rules)).'"';
        }, $html);
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p[style],br,strong,b,em,i,u,s,a[href|title],ul,ol,li[style],h2[style],h3[style],h4[style],blockquote,span[style]');
            $config->set('CSS.AllowedProperties', ['color', 'background-color', 'font-size', 'text-align', 'text-decoration']);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
            $config->set('HTML.Nofollow', true);
            $config->set('AutoFormat.RemoveEmpty', true);
            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
