<?php

namespace Tests\Unit;

use App\Billing\FeatureCatalog;
use PHPUnit\Framework\TestCase;

class FeatureCatalogTest extends TestCase
{
    public function test_every_key_has_exactly_one_definition(): void
    {
        $this->assertEqualsCanonicalizing(FeatureCatalog::KEYS, array_keys(FeatureCatalog::DEFINITIONS));
        $this->assertSame(count(FeatureCatalog::KEYS), array_sum(array_map('count', FeatureCatalog::groups())));
    }

    public function test_limits_read_with_their_units(): void
    {
        $this->assertSame('On', FeatureCatalog::formatLimit('seo.basic', null));
        $this->assertSame('Unlimited', FeatureCatalog::formatLimit('products.count', null));
        $this->assertSame('2 GB', FeatureCatalog::formatLimit('storage.media_bytes', 2147483648));
        $this->assertSame('256 MB', FeatureCatalog::formatLimit('database.storage_bytes', 268435456));
        $this->assertSame('1 seat', FeatureCatalog::formatLimit('staff.seats', 1));
        $this->assertSame('1,000 products', FeatureCatalog::formatLimit('products.count', 1000));
        $this->assertSame(13, FeatureCatalog::index('products.count'));
    }
}
