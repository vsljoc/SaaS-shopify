<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SafeRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SafeRedirectTest extends TestCase
{
    public static function accepted(): array
    {
        return [['/checkout'], ['/account/orders/ORD-7C2E91A4'], ['/cart?from=login']];
    }

    public static function rejected(): array
    {
        return [
            [null], [''], ['checkout'], ['//evil.example/x'], ['/\\evil.example'], ['https://evil.example/'],
            ['javascript:alert(1)'], ["/checkout\r\nLocation: https://evil.example"], [['/checkout']], ['/'.str_repeat('a', 300)],
        ];
    }

    #[DataProvider('accepted')]
    public function test_same_site_relative_paths_are_kept(string $path): void
    {
        $this->assertSame($path, SafeRedirect::path($path));
    }

    #[DataProvider('rejected')]
    public function test_anything_that_could_leave_the_site_is_dropped(mixed $value): void
    {
        $this->assertNull(SafeRedirect::path($value));
    }
}
