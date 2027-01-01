<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PlatformSettingsRepository;
use App\Site\Policies;
use Throwable;

/** Who runs the platform: for the About page, the legal pages and invoices. Entered in the console, or in PLATFORM_COMPANY_*. */
final class Company
{
    public const SETTING = 'company';

    public const FIELDS = ['legal_name', 'address', 'city', 'email', 'phone', 'hours', 'gstin', 'officer', 'story', 'refund_days'];

    /** What the console saved, read once per request. */
    private ?array $saved = null;

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    /** @return array<string, mixed> */
    public function details(): array
    {
        if ($this->saved === null) {
            try {
                $this->saved = array_filter($this->settings->read(self::SETTING), 'filled');
                $changed = $this->saved === [] ? null : $this->settings->lastChange(self::SETTING);
                $this->saved += ['changed' => $changed ? $changed['at']->format('j F Y') : null];
            } catch (Throwable) {
                $this->saved = [];
            }
        }
        $file = (array) config('platform.company');

        return $this->saved + array_filter(['legal_name' => $file['name'] ?? null, 'city' => $file['city'] ?? null, 'story' => $file['story'] ?? null, 'email' => $file['email'] ?? null], 'filled')
            + ['refund_days' => 7, 'changed' => null];
    }

    /** @param array<string, mixed> $given */
    public function save(array $given, int $actorId): void
    {
        $this->settings->write(self::SETTING, array_intersect_key($given, array_flip(self::FIELDS)), $actorId);
        $this->saved = null;
    }

    /** The legal pages people can open now. @return array<string, string> address => title */
    public function pages(): array
    {
        return Policies::missing($this->details()) === [] ? Policies::TITLES : [];
    }

    /** @return ?array<string, mixed> */
    public function page(string $slug): ?array
    {
        return Policies::page($slug, 'platform', (string) config('platform.name'), $this->details());
    }
}
