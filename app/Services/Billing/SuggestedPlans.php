<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
use App\Models\BillingPlan;
use App\Repositories\BillingPlanRepository;

/**
 * Plans and add-ons to start from, added with one click under Platform → Plans. They come switched off, so nothing is sold
 * before the platform owner looked at it. What is there already (same code or same name) stays as it is.
 */
final class SuggestedPlans
{
    private const GB = 1024 ** 3;

    private const MB = 1024 ** 2;

    public function __construct(private readonly BillingPlanRepository $plans) {}

    /** How many are not there yet. */
    public function missing(): int
    {
        return count($this->newPlans()) + count($this->newAddons());
    }

    public function add(): int
    {
        $added = 0;
        foreach ($this->newPlans() as $plan) {
            $this->plans->create($plan);
            $added++;
        }
        foreach ($this->newAddons() as $addon) {
            BillingAddon::create($addon);
            $added++;
        }

        return $added;
    }

    /** @return list<array<string, mixed>> */
    private function newPlans(): array
    {
        $there = BillingPlan::query()->whereNull('deleted_at')->pluck('code')->all();

        return array_values(array_filter($this->plans(), static fn (array $p): bool => ! in_array($p['code'], $there, true)));
    }

    /** @return list<array<string, mixed>> */
    private function newAddons(): array
    {
        $there = BillingAddon::query()->pluck('name')->all();

        return array_values(array_filter($this->addons(), static fn (array $a): bool => ! in_array($a['name'], $there, true)));
    }

    /** @return list<array<string, mixed>> */
    private function plans(): array
    {
        $ai = [
            'starter' => ['ai.assistants' => 1, 'ai.storefront_chatbot' => null, 'ai.monthly_credits' => 100, 'ai.deployments' => 1, 'ai.sources' => 20, 'ai.knowledge_bytes' => 10 * self::MB],
            'growth' => ['ai.assistants' => 2, 'ai.storefront_chatbot' => null, 'ai.monthly_credits' => 500, 'ai.deployments' => 2, 'ai.sources' => 100, 'ai.knowledge_bytes' => 50 * self::MB, 'ai.admin_assistant' => null],
            'pro' => ['ai.assistants' => 5, 'ai.storefront_chatbot' => null, 'ai.monthly_credits' => 2000, 'ai.deployments' => 5, 'ai.sources' => 500, 'ai.knowledge_bytes' => 200 * self::MB, 'ai.admin_assistant' => null, 'ai.models.advanced' => null],
        ];
        $meetings = [
            'starter' => ['calendar.event_types' => 3],
            'growth' => ['calendar.event_types' => 15, 'calendar.sync' => null, 'calendar.payments' => null],
            'pro' => ['calendar.event_types' => null, 'calendar.sync' => null, 'calendar.payments' => null, 'calendar.video' => 3000, 'calendar.api' => null],
        ];
        $base = [
            'starter' => ['staff.seats' => 2, 'storage.media_bytes' => 2 * self::GB, 'mcp.connect' => null],
            'growth' => ['staff.seats' => 5, 'storage.media_bytes' => 10 * self::GB, 'mcp.connect' => null],
            'pro' => ['staff.seats' => 15, 'storage.media_bytes' => 30 * self::GB, 'mcp.connect' => null],
        ];
        $store = [
            'starter' => ['site.ecommerce' => null, 'products.count' => 250, 'inventory.places' => 1],
            'growth' => ['site.ecommerce' => null, 'products.count' => 2000, 'inventory.marketplaces' => 2, 'inventory.orders' => 500, 'inventory.places' => 1],
            'pro' => ['site.ecommerce' => null, 'products.count' => 10000, 'inventory.marketplaces' => 6, 'inventory.orders' => 3000, 'inventory.places' => 5, 'inventory.purchases' => null],
        ];
        $website = ['site.dynamic_website' => null];
        $sites = fn (int $many): array => ['sites.count' => $many];
        // For people who only want the chatbot or the booking page, on a site they have elsewhere. One site is always free.
        $only = ['staff.seats' => 2, 'storage.media_bytes' => self::GB, 'mcp.connect' => null] + $sites(1);
        $plan = fn (string $code, string $category, string $name, string $summary, array $rupees, array $dollars, bool $best, array ...$features): array => [
            'code' => $code, 'category' => $category, 'name' => $name, 'summary' => $summary, 'highlighted' => $best, 'active' => false,
            'prices' => ['INR' => ['monthly' => $rupees[0] * 100, 'annual' => $rupees[1] * 100], 'USD' => ['monthly' => $dollars[0] * 100, 'annual' => $dollars[1] * 100]],
            'features' => $this->features(array_merge(...$features)),
        ];

        return [
            $plan('store-starter', 'ecommerce', 'Starter', 'For a first shop that sells on its own site.', [399, 3990], [5, 50], false, $base['starter'], $sites(1), $store['starter'], $ai['starter'], $meetings['starter']),
            $plan('store-growth', 'ecommerce', 'Growth', 'For a shop that also sells on marketplaces.', [999, 9990], [12, 120], true, $base['growth'], $sites(2), $store['growth'], $ai['growth'], $meetings['growth']),
            $plan('store-pro', 'ecommerce', 'Pro', 'For a team with many orders and several warehouses.', [2999, 29990], [36, 360], false, $base['pro'], $sites(5), $store['pro'], $ai['pro'], $meetings['pro']),
            $plan('website-starter', 'dynamic_website', 'Website Starter', 'A website that answers questions and takes bookings.', [249, 2490], [3, 30], false, $base['starter'], $sites(1), $website, $ai['starter'], $meetings['starter']),
            $plan('website-growth', 'dynamic_website', 'Website Growth', 'For a team that lives from its bookings.', [699, 6990], [8, 80], true, $base['growth'], $sites(2), $website, $ai['growth'], $meetings['growth']),
            $plan('chatbot-starter', 'chatbot', 'Chatbot', 'One chatbot for a site you have already.', [299, 2990], [4, 40], false, $only, ['ai.monthly_credits' => 300] + $ai['starter']),
            $plan('chatbot-pro', 'chatbot', 'Chatbot Pro', 'Several chatbots, with your team in the inbox.', [999, 9990], [12, 120], true, $only, ['staff.seats' => 5], $ai['growth'], ['ai.assistants' => 5, 'ai.deployments' => 5, 'ai.monthly_credits' => 1500]),
            $plan('booking-starter', 'booking', 'Booking', 'A booking page with your own calendar.', [199, 1990], [3, 30], false, $only, ['calendar.event_types' => 5, 'calendar.sync' => null]),
            $plan('booking-pro', 'booking', 'Booking Pro', 'Paid bookings and video meetings for a team.', [699, 6990], [8, 80], true, $only, ['staff.seats' => 5], $meetings['growth'], ['calendar.event_types' => null, 'calendar.video' => 1000]),
            $plan('all-growth', 'all', 'All in one', 'Sites, a store, chatbots and bookings in one plan.', [1499, 14990], [18, 180], true, $base['growth'], $website, $store['growth'], $ai['growth'], $meetings['growth'], $sites(3)),
            $plan('all-pro', 'all', 'All in one Pro', 'Everything, for several businesses or an agency.', [3499, 34990], [42, 420], false, $base['pro'], $website, $store['pro'], $ai['pro'], $meetings['pro'], $sites(10)),
            $plan('website-pro', 'dynamic_website', 'Website Pro', 'Video meetings, the booking API and room for everybody.', [1999, 19990], [24, 240], false, $base['pro'], ['storage.media_bytes' => 20 * self::GB], $sites(5), $website, $ai['pro'], ['ai.monthly_credits' => 1000], $meetings['pro']),
        ];
    }

    /** All features, those named here switched on. @param array<string, ?int> $on @return list<array{key: string, enabled: bool, limit: ?int}> */
    private function features(array $on): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, 'enabled' => array_key_exists($key, $on), 'limit' => $on[$key] ?? null], FeatureCatalog::KEYS);
    }

    /** @return list<array<string, mixed>> */
    private function addons(): array
    {
        return [
            ['name' => 'Extra team member', 'summary' => 'One more person who works with you.', 'feature_key' => 'staff.seats', 'amount' => 1, 'monthly_minor' => 9900, 'annual_minor' => 99000, 'most' => 20],
            ['name' => 'Extra site', 'summary' => 'One more website or store.', 'feature_key' => 'sites.count', 'amount' => 1, 'monthly_minor' => 14900, 'annual_minor' => 149000, 'most' => 50],
            ['name' => '10 GB more storage', 'summary' => 'Room for more pictures.', 'feature_key' => 'storage.media_bytes', 'amount' => 10 * self::GB, 'monthly_minor' => 24900, 'annual_minor' => 249000, 'most' => 20],
            ['name' => 'Extra marketplace', 'summary' => 'Connect one more marketplace where you sell.', 'feature_key' => 'inventory.marketplaces', 'amount' => 1, 'monthly_minor' => 19900, 'annual_minor' => 199000, 'most' => 10, 'category' => 'ecommerce'],
            ['name' => '500 more marketplace orders', 'summary' => 'A month, on top of your plan.', 'feature_key' => 'inventory.orders', 'amount' => 500, 'monthly_minor' => 29900, 'annual_minor' => 299000, 'most' => 20, 'category' => 'ecommerce'],
            ['name' => '1,000 video meeting minutes', 'summary' => 'A month, also for plans without video. Everybody in a meeting counts: 30 minutes with 2 people use 60.', 'feature_key' => 'calendar.video', 'amount' => 1000, 'monthly_minor' => 29900, 'annual_minor' => 299000, 'most' => 50],
            ['name' => 'Footer without our name', 'summary' => 'Takes “Made with '.config('platform.name').'” off your site.', 'feature_key' => 'branding.remove', 'amount' => null, 'monthly_minor' => 19900, 'annual_minor' => 199000, 'most' => 1],
            ['name' => 'We set up your store', 'summary' => 'You send us your products and pictures, we do the rest. Paid once.', 'feature_key' => null, 'amount' => null, 'repeats' => false, 'once_minor' => 499900, 'most' => 1, 'category' => 'ecommerce'],
        ];
    }
}
