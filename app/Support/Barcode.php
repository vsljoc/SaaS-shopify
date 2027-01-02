<?php

declare(strict_types=1);

namespace App\Support;

/** A Code 128 barcode as an SVG drawing, for labels printed here. */
final class Barcode
{
    /** Bar and gap widths of the 107 signs of Code 128. */
    private const SIGNS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';

    /** The signs for a text: start, one for each letter (code set B), the check sign, stop. @return list<int> */
    public static function signs(string $text): array
    {
        $signs = [104];
        $sum = 104;
        foreach (str_split((string) preg_replace('/[^\x20-\x7e]/', '', $text)) as $i => $letter) {
            $sign = ord($letter) - 32;
            $signs[] = $sign;
            $sum += $sign * ($i + 1);
        }

        return [...$signs, $sum % 103, 106];
    }

    public static function svg(string $text, int $height = 60): string
    {
        $widths = explode(' ', self::SIGNS);
        $x = 10; // the quiet zone a scanner needs
        $bars = '';
        foreach (self::signs($text) as $sign) {
            foreach (str_split($widths[$sign]) as $i => $w) {
                if ($i % 2 === 0) {
                    $bars .= 'M'.$x.' 0h'.$w.'v'.$height.'h-'.$w.'z';
                }
                $x += (int) $w;
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.($x + 10).' '.$height.'" preserveAspectRatio="none" role="img" aria-label="Barcode of '.e($text).'"><path fill="#000" d="'.$bars.'"/></svg>';
    }
}
