<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\QrCode;
use App\Support\Totp;
use PHPUnit\Framework\TestCase;

final class TwoStepCodesTest extends TestCase
{
    public function test_codes_are_those_of_the_standard(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890", RFC 6238 appendix B
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, Totp::at($secret, intdiv($time, 30)));
        }
        $this->assertSame(1, Totp::slot($secret, '287082', null, 59));
        $this->assertSame(1, Totp::slot($secret, '287082', null, 89));
        $this->assertNull(Totp::slot($secret, '287082', null, 120));
        $this->assertNull(Totp::slot($secret, '287082', 1, 59), 'used before');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::secret());
    }

    public function test_the_picture_follows_the_standard(): void
    {
        // The worked example of ISO 18004 for version 1-M, and its format and version bits.
        $this->assertSame([196, 35, 39, 119, 235, 215, 231, 226, 93, 23], QrCode::correction([32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17], 10));
        $this->assertSame('101010000010010', str_pad(decbin(QrCode::remainder(0, 10, 0x537) ^ 0x5412), 15, '0', STR_PAD_LEFT));
        $this->assertSame('000111110010010100', str_pad(decbin(7 << 12 | QrCode::remainder(7, 12, 0x1F25)), 18, '0', STR_PAD_LEFT));
        foreach ([10, 100, 130, 200] as $length) {
            $text = substr(str_repeat('otpauth://totp/Studio?secret=ABC&', 8), 0, $length);
            $this->assertSame($text, $this->read(QrCode::grid($text)));
        }
    }

    /** Reads the text back out of the picture, by the book and not with the code that drew it. */
    private function read(array $grid): string
    {
        $n = count($grid);
        $version = ($n - 17) / 4;
        $marks = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]][$version];
        $fixed = function (int $x, int $y) use ($n, $version, $marks): bool {
            if ($x === 6 || $y === 6 || ($x < 9 && $y < 9) || ($x >= $n - 8 && $y < 9) || ($x < 9 && $y >= $n - 8)) {
                return true;
            }
            if ($version >= 7 && (($y < 6 && $x >= $n - 11) || ($x < 6 && $y >= $n - 11))) {
                return true;
            }
            foreach ($marks as $my) {
                foreach ($marks as $mx) {
                    $corner = ($mx === 6 && $my === 6) || ($mx === 6 && $my === $n - 7) || ($my === 6 && $mx === $n - 7);
                    if (! $corner && abs($x - $mx) <= 2 && abs($y - $my) <= 2) {
                        return true;
                    }
                }
            }

            return false;
        };
        $bits = '';
        $columns = array_values(array_filter(range($n - 1, 0), fn ($x) => $x !== 6));
        foreach (array_chunk($columns, 2) as $i => $pair) {
            foreach ($i % 2 === 0 ? range($n - 1, 0) : range(0, $n - 1) as $y) {
                foreach ($pair as $x) {
                    if (! $fixed($x, $y)) {
                        $bits .= ($grid[$y][$x] !== (($x + $y) % 2 === 0)) ? '1' : '0';
                    }
                }
            }
        }
        $words = array_map(bindec(...), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8));
        $sizes = [1 => [16], 2 => [28], 3 => [44], 4 => [32, 32], 5 => [43, 43], 6 => [27, 27, 27, 27], 7 => [31, 31, 31, 31], 8 => [38, 38, 39, 39], 9 => [36, 36, 36, 37, 37], 10 => [43, 43, 43, 43, 44]][$version];
        $blocks = array_fill(0, count($sizes), []);
        for ($i = 0, $at = 0; $i < max($sizes); $i++) {
            foreach ($sizes as $b => $size) {
                if ($i < $size) {
                    $blocks[$b][] = $words[$at++];
                }
            }
        }
        $data = implode('', array_map(fn ($w) => str_pad(decbin($w), 8, '0', STR_PAD_LEFT), array_merge(...$blocks)));
        $this->assertSame('0100', substr($data, 0, 4));
        $head = $version < 10 ? 8 : 16;
        $length = bindec(substr($data, 4, $head));

        return implode('', array_map(fn ($b) => chr(bindec($b)), str_split(substr($data, 4 + $head, $length * 8), 8)));
    }
}
