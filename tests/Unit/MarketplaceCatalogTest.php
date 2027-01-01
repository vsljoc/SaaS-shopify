<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Platform\MarketplaceCatalog;
use App\Platform\ToolCatalog;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\Connector;
use App\Services\Inventory\Connectors\SignInConnector;
use App\Services\Inventory\MarketplaceApps;
use Tests\TestCase;

/** Every marketplace has its switch, and what is connected directly has a class and complete instructions. */
final class MarketplaceCatalogTest extends TestCase
{
    public function test_every_marketplace_has_its_own_switch(): void
    {
        $switches = array_filter(array_keys(ToolCatalog::all()), static fn (string $key): bool => str_starts_with($key, 'inventory.') && ! in_array($key, ['inventory.analytics', 'inventory.purchases', 'inventory.bundles', 'inventory.places', 'inventory.alerts', 'inventory.prices'], true));
        $this->assertEqualsCanonicalizing(array_map(static fn (string $kind): string => 'inventory.'.$kind, array_keys(MarketplaceCatalog::all())), array_values($switches));
        $this->assertTrue(ToolCatalog::find('inventory')['starts_off']);
    }

    public function test_what_needs_an_approval_first_starts_off(): void
    {
        $groups = [];
        foreach (array_keys(MarketplaceCatalog::all()) as $kind) {
            $switch = ToolCatalog::find('inventory.'.$kind);
            $this->assertSame('platform.marketplaces', $switch['at'], $kind);
            $this->assertSame(MarketplaceCatalog::approval($kind) === 'first', $switch['starts_off'] ?? false, $kind);
            $groups[MarketplaceCatalog::approval($kind)][] = $kind;
        }
        $this->assertSame(['amazon', 'flipkart'], $groups['first']);
        $this->assertSame(['shopify', 'ebay', 'etsy', 'walmart'], $groups['later']);
        $this->assertSame(['woocommerce', 'meesho', 'myntra', 'ajio', 'nykaa', 'snapdeal', 'jiomart', 'tatacliq', 'other'], $groups['none']);
    }

    public function test_every_entry_is_complete(): void
    {
        $sync = app(ChannelSync::class);
        foreach (MarketplaceCatalog::all() as $kind => $market) {
            $this->assertMatchesRegularExpression('/^[a-z]{1,20}$/', $kind);
            if ($market['by'] === 'file') {
                $this->assertContains($kind, MarketplaceCatalog::byFile());
                continue;
            }
            $this->assertInstanceOf(Connector::class, $sync->connector($kind));
            $this->assertGreaterThanOrEqual(5, $market['every'], $kind);
            if ($market['by'] === 'signin') {
                $this->assertContains($kind, MarketplaceCatalog::bySignIn());
                $this->assertInstanceOf(SignInConnector::class, $sync->connector($kind));
                $this->assertArrayHasKey('client_id', MarketplaceApps::FIELDS[$kind]);
                // Only names that never go back into a form may be secret (bootstrap/app.php, dontFlash).
                $this->assertSame(['client_secret'], array_keys(array_filter(MarketplaceApps::FIELDS[$kind], static fn (array $f): bool => $f['secret'] ?? false)), $kind);
                $this->assertNotEmpty(config('inventory.'.$kind.'.sign_in_url'));
                continue;
            }
            $this->assertSame('api', $market['by'], $kind);
            $this->assertNotEmpty($market['steps'], $kind);
            if ($market['app'] ?? false) {
                // Connected with keys, or through an app of ours.
                $this->assertContains($kind, MarketplaceCatalog::withOurApp());
                $this->assertNotContains($kind, MarketplaceCatalog::bySignIn());
                $this->assertInstanceOf(SignInConnector::class, $sync->connector($kind));
                $this->assertSame(['client_secret'], array_keys(array_filter(MarketplaceApps::FIELDS[$kind], static fn (array $f): bool => $f['secret'] ?? false)), $kind);
            }
            foreach ($market['fields'] as $name => $field) {
                $this->assertContains($field['type'], ['text', 'password', 'select'], $kind.' '.$name);
                // What is secret is never put back into a form (bootstrap/app.php, dontFlash).
                $this->assertSame(in_array($name, ['client_secret', 'refresh_token', 'admin_token'], true), $field['type'] === 'password', $kind.' '.$name);
            }
        }
    }
}
