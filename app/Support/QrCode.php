<?php

declare(strict_types=1);

namespace App\Support;

use LengthException;

/** A QR code as an SVG picture, drawn here so that a sign-in secret never goes to another server. Up to 213 bytes, error correction M. */
final class QrCode
{
    /** version => [error correction bytes of a block, sizes of the blocks] */
    private const BLOCKS = [
        1 => [10, [16]], 2 => [16, [28]], 3 => [26, [44]], 4 => [18, [32, 32]], 5 => [24, [43, 43]], 6 => [16, [27, 27, 27, 27]],
        7 => [18, [31, 31, 31, 31]], 8 => [22, [38, 38, 39, 39]], 9 => [22, [36, 36, 36, 37, 37]], 10 => [26, [43, 43, 43, 43, 44]],
    ];

    private const MARKS = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    /** @var list<list<?bool>> */
    private array $grid;

    private int $size;

    private function __construct(private readonly int $version)
    {
        $this->size = 17 + 4 * $version;
        $this->grid = array_fill(0, $this->size, array_fill(0, $this->size, null));
    }

    public static function svg(string $text, string $label): string
    {
        $grid = self::grid($text);
        $path = '';
        foreach ($grid as $y => $row) {
            foreach ($row as $x => $dark) {
                $path .= $dark ? 'M'.($x + 4).' '.($y + 4).'h1v1h-1z' : '';
            }
        }
        $all = count($grid) + 8;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$all.' '.$all.'" role="img" aria-label="'.e($label).'" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h'.$all.'v'.$all.'H0z"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    /** @return list<list<bool>> rows of dark and light */
    public static function grid(string $text): array
    {
        foreach (self::BLOCKS as $version => [, $blocks]) {
            if (strlen($text) + ($version < 10 ? 2 : 3) <= array_sum($blocks)) {
                $code = new self($version);
                $code->draw(self::codewords($text, $version));

                return array_map(static fn (array $row): array => array_map(boolval(...), $row), $code->grid);
            }
        }
        throw new LengthException('This text is too long for a code.');
    }

    /** @return list<int> data and error correction, in the order they are drawn */
    private static function codewords(string $text, int $version): array
    {
        [$extra, $sizes] = self::BLOCKS[$version];
        $room = array_sum($sizes) * 8;
        $bits = '0100'.str_pad(decbin(strlen($text)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $letter) {
            $bits .= str_pad(decbin(ord($letter)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $room - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $data = array_map(static fn (string $b): int => (int) bindec($b), str_split($bits, 8));
        for ($i = 0; count($data) < $room / 8; $i++) {
            $data[] = $i % 2 === 0 ? 236 : 17;
        }
        $blocks = [];
        foreach ($sizes as $size) {
            $blocks[] = array_splice($data, 0, $size);
        }
        $checks = array_map(static fn (array $block): array => self::correction($block, $extra), $blocks);
        $all = [];
        foreach ([$blocks, $checks] as $set) {
            for ($i = 0; $i < max(array_map(count(...), $set)); $i++) {
                foreach ($set as $block) {
                    if (isset($block[$i])) {
                        $all[] = $block[$i];
                    }
                }
            }
        }

        return $all;
    }

    /** Reed-Solomon over GF(256). @param list<int> $data @return list<int> */
    public static function correction(array $data, int $count): array
    {
        $by = [1];
        for ($i = 0, $root = 1; $i < $count; $i++, $root = self::times($root, 2)) {
            $next = array_fill(0, count($by) + 1, 0);
            foreach ($by as $j => $factor) {
                $next[$j] ^= $factor;
                $next[$j + 1] ^= self::times($factor, $root);
            }
            $by = $next;
        }
        $rest = [...$data, ...array_fill(0, $count, 0)];
        foreach (array_keys($data) as $i) {
            if (($lead = $rest[$i]) !== 0) {
                foreach ($by as $j => $factor) {
                    $rest[$i + $j] ^= self::times($factor, $lead);
                }
            }
        }

        return array_slice($rest, count($data));
    }

    private static function times(int $a, int $b): int
    {
        for ($sum = 0; $b > 0; $b >>= 1) {
            $sum ^= ($b & 1) ? $a : 0;
            $a = ($a << 1) ^ (($a & 128) ? 0x11D : 0);
        }

        return $sum;
    }

    /** @param list<int> $words */
    private function draw(array $words): void
    {
        $last = $this->size - 1;
        foreach ([[3, 3], [$last - 3, 3], [3, $last - 3]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $ring = max(abs($dx), abs($dy));
                    if ($cy + $dy >= 0 && $cy + $dy <= $last && $cx + $dx >= 0 && $cx + $dx <= $last) {
                        $this->grid[$cy + $dy][$cx + $dx] = $ring !== 2 && $ring !== 4;
                    }
                }
            }
        }
        $marks = self::MARKS[$this->version];
        foreach ($marks as $i => $cy) {
            foreach ($marks as $j => $cx) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === count($marks) - 1) || ($j === 0 && $i === count($marks) - 1)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->grid[$cy + $dy][$cx + $dx] = max(abs($dx), abs($dy)) !== 1;
                    }
                }
            }
        }
        for ($i = 8; $i <= $last - 8; $i++) {
            $this->grid[6][$i] = $this->grid[$i][6] = $i % 2 === 0;
        }
        $this->facts();

        // Two columns at a time from the right, up and down in turn; the pattern (x + y) % 2 is laid over.
        $at = 0;
        $up = true;
        for ($right = $last; $right >= 1; $right -= 2, $up = ! $up) {
            $right = $right === 6 ? 5 : $right;
            for ($i = 0; $i <= $last; $i++) {
                $y = $up ? $last - $i : $i;
                foreach ([$right, $right - 1] as $x) {
                    if ($this->grid[$y][$x] === null) {
                        $bit = isset($words[$at >> 3]) && ($words[$at >> 3] >> (7 - ($at & 7)) & 1) === 1;
                        $this->grid[$y][$x] = $bit !== (($x + $y) % 2 === 0);
                        $at++;
                    }
                }
            }
        }
    }

    /** The format (correction M, pattern 0), and from version 7 the version, each with its own correction. */
    private function facts(): void
    {
        $last = $this->size - 1;
        $format = self::remainder(0, 10, 0x537) ^ 0x5412;
        $bit = static fn (int $of, int $i): bool => ($of >> $i & 1) === 1;
        for ($i = 0; $i < 15; $i++) {
            $on = $bit($format, $i);
            // Beside the top left corner, going round it.
            [$x, $y] = $i < 6 ? [8, $i] : ($i < 8 ? [8, $i + 1] : ($i === 8 ? [7, 8] : [14 - $i, 8]));
            $this->grid[$y][$x] = $on;
            // And once more, split over the two other corners.
            [$x, $y] = $i < 8 ? [$last - $i, 8] : [8, $last - 14 + $i];
            $this->grid[$y][$x] = $on;
        }
        $this->grid[$last - 7][8] = true;
        if ($this->version >= 7) {
            $version = $this->version << 12 | self::remainder($this->version, 12, 0x1F25);
            for ($i = 0; $i < 18; $i++) {
                $this->grid[intdiv($i, 3)][$last - 10 + $i % 3] = $this->grid[$last - 10 + $i % 3][intdiv($i, 3)] = $bit($version, $i);
            }
        }
    }

    public static function remainder(int $value, int $bits, int $by): int
    {
        $rest = $value;
        for ($i = 0; $i < $bits; $i++) {
            $rest = ($rest << 1) ^ (($rest >> ($bits - 1)) * $by);
        }

        return $rest;
    }
}
