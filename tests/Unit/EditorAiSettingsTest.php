<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\PlatformSettingsRepository;
use App\Services\EditorAiSettings;
use Illuminate\Support\Facades\Crypt;
use Mockery;
use Tests\TestCase;

final class EditorAiSettingsTest extends TestCase
{
    public function test_key_is_encrypted_and_only_active_with_explicit_consent(): void
    {
        $repository = Mockery::mock(PlatformSettingsRepository::class);
        $repository->shouldReceive('read')->andReturn([]);
        $repository->shouldReceive('write')->once()->with('editor_ai', Mockery::on(function (array $value): bool {
            $this->assertNotSame('sk-test-secret-1234567890', $value['encrypted_api_key']);
            $this->assertSame('sk-test-secret-1234567890', Crypt::decryptString($value['encrypted_api_key']));
            $this->assertFalse($value['enabled']);
            return true;
        }), 42);

        (new EditorAiSettings($repository))->save(true, false, 'gpt-4.1-mini', 'sk-test-secret-1234567890', false, 42);
    }
}
