<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Like;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LikeTest extends TestCase
{
    #[DataProvider('searches')]
    public function test_signs_in_a_search_are_plain_characters(string $text, string $words, bool $found): void
    {
        $this->assertSame($found, (bool) DB::selectOne("select (? like ? escape '!') as found", [$text, Like::has($words)])->found);
    }

    public static function searches(): array
    {
        return [['brass lamp', 'lamp', true], ['50% off', '50%', true], ['500 off', '50%', false], ['a_b', 'a_b', true], ['axb', 'a_b', false],
            ['wow! now', 'wow!', true], ['wow now', 'wow!', false], ['a\\b', 'a\\b', true], ["o'neil", "o'neil", true]];
    }

    /** The server runs PHP 8.3, where a backslash before a closing quote breaks the query. Newer versions hide that. */
    public function test_no_query_escapes_with_a_backslash(): void
    {
        $bad = [];
        foreach (['app', 'Modules', 'database', 'routes'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && preg_match("/escape\\s+\\\\?'\\\\/i", (string) file_get_contents($file->getPathname()))) {
                    $bad[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $bad, "Use App\\Support\\Like and escape '!'.");
    }
}
