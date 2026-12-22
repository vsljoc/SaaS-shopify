<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PlatformSettingsRepository;
use Illuminate\Support\Facades\Crypt;

final class EditorAiSettings
{
    private const KEY = 'editor_ai';

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    public function overview(): array
    {
        $saved = $this->settings->read(self::KEY);
        return [
            'enabled' => (bool) ($saved['enabled'] ?? false),
            'model' => (string) ($saved['model'] ?? 'gpt-6-luna'),
            'has_key' => is_string($saved['encrypted_api_key'] ?? null) && $saved['encrypted_api_key'] !== '',
            'consent' => (bool) ($saved['consent'] ?? false),
        ];
    }

    public function apiKey(): ?string
    {
        $saved = $this->settings->read(self::KEY);
        if (! ($saved['enabled'] ?? false) || ! ($saved['consent'] ?? false)
            || ! is_string($saved['encrypted_api_key'] ?? null)) {
            return null;
        }
        return Crypt::decryptString($saved['encrypted_api_key']);
    }

    public function model(): string
    {
        return $this->overview()['model'];
    }

    public function save(bool $enabled, bool $consent, string $model, ?string $apiKey, bool $removeKey, int $actorId): void
    {
        $saved = $this->settings->read(self::KEY);
        if ($removeKey) {
            unset($saved['encrypted_api_key']);
            $enabled = false;
        } elseif ($apiKey !== null && trim($apiKey) !== '') {
            $saved['encrypted_api_key'] = Crypt::encryptString(trim($apiKey));
        }
        $saved['consent'] = $consent;
        $saved['enabled'] = $enabled && $consent && isset($saved['encrypted_api_key']);
        $saved['model'] = $model;
        $this->settings->write(self::KEY, $saved, $actorId);
    }
}
