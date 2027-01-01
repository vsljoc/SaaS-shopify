<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Our own apps at the marketplaces where sellers sign in (MarketplaceCatalog::withOurApp). The platform owner applies
 * for them and enters their keys once. Secrets are stored encrypted and never shown again.
 *
 * "Open" means for Shopify only what our own pages show: the way to the app in the Shopify App Store instead of the form
 * for the seller's own keys. Who may install the app is decided by Shopify, so whoever comes from there is let in.
 */
final class MarketplaceApps
{
    public const SETTING = 'marketplace_apps';

    /** What the platform owner enters: name => label, hint, form, and whether it is secret. What is optional is needed to open the app to everybody. */
    public const FIELDS = [
        'shopify' => [
            'client_id' => ['label' => 'Client ID', 'form' => '/^[A-Za-z0-9]{20,80}$/'],
            'client_secret' => ['label' => 'Client secret', 'form' => '/^[A-Za-z0-9_]{20,200}$/', 'secret' => true],
            'listing' => ['label' => 'Address in the Shopify App Store', 'hint' => 'Once Shopify has approved the app. For example https://apps.shopify.com/your-app', 'form' => '/^https:\/\/apps\.shopify\.com\/[a-z0-9][a-z0-9-]{1,100}$/', 'optional' => true,
                'wrong' => 'Copy the address of your app\'s page in the Shopify App Store. It begins with https://apps.shopify.com/', 'missing' => 'Enter the address of your app in the Shopify App Store. Your customers are sent there.'],
        ],
        'ebay' => [
            'client_id' => ['label' => 'App ID (Client ID)', 'form' => '/^(?!.*-SBX-)[A-Za-z0-9._-]{8,120}$/', 'wrong' => 'Copy the App ID from the Production column. A Sandbox one does not reach real shops.'],
            'client_secret' => ['label' => 'Cert ID (Client Secret)', 'form' => '/^(?!SBX-)[A-Za-z0-9._-]{8,120}$/', 'secret' => true, 'wrong' => 'Copy the Cert ID from the Production column. A Sandbox one does not reach real shops.'],
            'ru_name' => ['label' => 'RuName', 'hint' => 'eBay makes it when you add the return address. It is a name, not an address.', 'form' => '/^[A-Za-z0-9._-]{5,120}$/'],
        ],
        'etsy' => [
            'client_id' => ['label' => 'Keystring', 'form' => '/^[A-Za-z0-9]{10,60}$/'],
            'client_secret' => ['label' => 'Shared secret', 'form' => '/^[A-Za-z0-9]{6,60}$/', 'secret' => true],
        ],
        'walmart' => [
            'client_id' => ['label' => 'Client ID', 'form' => '/^[A-Za-z0-9._-]{8,200}$/'],
            'client_secret' => ['label' => 'Client secret', 'form' => '/^[A-Za-z0-9._+\/=-]{8,500}$/', 'secret' => true],
        ],
    ];

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    public function ready(string $kind): bool
    {
        $saved = $this->saved()[$kind] ?? [];

        return isset(self::FIELDS[$kind]) && array_diff_key(array_filter(self::FIELDS[$kind], static fn (array $f): bool => ! ($f['optional'] ?? false)), array_filter($saved)) === [];
    }

    /** May this person connect directly? Until the owner opens an app to everybody, only they can try it. */
    public function openTo(string $kind, User $user): bool
    {
        return $this->ready($kind) && ($this->isOpen($kind) || $user->isSuperAdmin());
    }

    public function isOpen(string $kind): bool
    {
        return (bool) ($this->saved()[$kind]['open'] ?? false);
    }

    /** @return array<string, string>|null null while the app is not set up */
    public function keys(string $kind): ?array
    {
        if (! $this->ready($kind)) {
            return null;
        }
        $saved = $this->saved()[$kind];
        $keys = [];
        foreach (self::FIELDS[$kind] as $name => $field) {
            $value = (string) ($saved[$name] ?? '');
            $keys[$name] = ($field['secret'] ?? false) ? Crypt::decryptString($value) : $value;
        }

        return $keys;
    }

    /** What may be shown again: never a secret. @return array<string, string> */
    public function shown(string $kind): array
    {
        return array_filter(array_intersect_key($this->saved()[$kind] ?? [], array_filter(self::FIELDS[$kind], static fn (array $f): bool => ! ($f['secret'] ?? false))));
    }

    /** @param array<string, string> $keys every field of the app */
    public function save(string $kind, array $keys, bool $open, int $actorId): void
    {
        $app = ['open' => $open];
        foreach (self::FIELDS[$kind] as $name => $field) {
            $app[$name] = ($field['secret'] ?? false) ? Crypt::encryptString($keys[$name]) : ($keys[$name] ?? '');
        }
        $this->write([$kind => $app] + $this->saved(), $actorId);
        Cache::forget($this->flag($kind));
    }

    public function remove(string $kind, int $actorId): void
    {
        $this->write(array_diff_key($this->saved(), [$kind => true]), $actorId);
        Cache::forget($this->flag($kind));
    }

    /** The marketplace said our own keys are wrong: no seller can fix that, so the platform owner is told. */
    public function refused(string $kind): void
    {
        Cache::put($this->flag($kind), true, now()->addDay());
    }

    public function accepted(string $kind): void
    {
        Cache::forget($this->flag($kind));
    }

    public function wasRefused(string $kind): bool
    {
        return $this->ready($kind) && Cache::get($this->flag($kind)) === true;
    }

    private function saved(): array
    {
        return $this->settings->read(self::SETTING);
    }

    private function write(array $saved, int $actorId): void
    {
        $this->settings->write(self::SETTING, $saved, $actorId);
    }

    private function flag(string $kind): string
    {
        return 'inventory.app-refused.'.$kind;
    }
}
