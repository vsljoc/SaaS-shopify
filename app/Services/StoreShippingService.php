<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Repositories\StoreSettingsRepository;
use App\Shipping\IndianStates;
use App\Shipping\PlatformShipping;
use App\Shipping\ShippingSettings;
use Illuminate\Support\Facades\Gate;

/** Store → Shipping and Platform console → Shipping (design/notes/PAYMENTS.md). */
class StoreShippingService
{
    public function __construct(
        private readonly StoreSettingsRepository $store,
        private readonly PlatformSettingsRepository $platform,
    ) {}

    /** @return array{shipping: array, platform: array, states: list<string>} */
    public function page(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);

        return [
            'shipping' => ShippingSettings::normalise($this->store->read($site, ShippingSettings::KEY)),
            'platform' => $this->platformCard(),
            'states' => IndianStates::LIST,
        ];
    }

    public function save(User $actor, Tenant $site, array $document): void
    {
        $this->authorize($actor, $site);
        $this->store->write($site, ShippingSettings::KEY, ShippingSettings::normalise($document));
    }

    public function platformCard(): array
    {
        return PlatformShipping::normalise($this->platform->read(PlatformShipping::KEY));
    }

    public function savePlatformCard(User $actor, array $card): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $this->platform->write(PlatformShipping::KEY, PlatformShipping::normalise($card), (int) $actor->getKey());
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce', 404);
        abort_unless($actor->can('manage', $site), 403);
    }
}
