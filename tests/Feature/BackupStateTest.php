<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\BackupState;
use Tests\TestCase;

final class BackupStateTest extends TestCase
{
    public function test_the_platform_owner_sees_whether_backups_can_be_trusted(): void
    {
        $dir = sys_get_temp_dir().'/studio-backup-notes-'.bin2hex(random_bytes(6));
        mkdir($dir);
        config(['platform.backup_notes' => $dir]);
        $say = function (string $file, array $data) use ($dir): ?array {
            file_put_contents($dir.'/'.$file, json_encode($data));

            return app(BackupState::class)->read();
        };
        try {
            $this->assertNull(app(BackupState::class)->read());
            $now = now()->utc()->format('Y-m-d\TH:i:s\Z');
            $this->assertTrue($say('last.json', ['at' => $now, 'ok' => true, 'bytes' => 5, 'offsite' => 'ok'])['good']);
            $this->assertFalse($say('last.json', ['at' => $now, 'ok' => true, 'bytes' => 5, 'offsite' => 'failed'])['good']);
            $this->assertFalse($say('last.json', ['at' => now()->subDays(3)->utc()->format('Y-m-d\TH:i:s\Z'), 'ok' => true, 'bytes' => 5, 'offsite' => 'ok'])['good']);
            $this->assertFalse($say('last.json', ['at' => $now, 'ok' => false, 'bytes' => 0, 'offsite' => 'off'])['good']);
            $say('last.json', ['at' => $now, 'ok' => true, 'bytes' => 5, 'offsite' => 'ok']);
            $this->assertFalse($say('check.json', ['at' => $now, 'ok' => false])['good']);
            $this->assertTrue($say('check.json', ['at' => $now, 'ok' => true])['good']);
        } finally {
            @unlink($dir.'/last.json');
            @unlink($dir.'/check.json');
            rmdir($dir);
        }
    }
}
