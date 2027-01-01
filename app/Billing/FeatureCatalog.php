<?php

declare(strict_types=1);

namespace App\Billing;

/**
 * Every feature a plan version grants or withholds. KEYS is the stored contract (every version
 * carries all of them); DEFINITIONS adds what people read: a label, a group, and for metered
 * features the unit their limit is counted in. A null unit means the feature is on or off only.
 */
final class FeatureCatalog
{
    public const KEYS = [
        'site.ecommerce', 'site.dynamic_website', 'builder.visual_editor',
        'builder.custom_sections', 'seo.basic', 'seo.advanced',
        'analytics.basic', 'analytics.advanced', 'ai.content_generation',
        'ai.admin_assistant', 'ai.storefront_chatbot', 'storage.media_bytes',
        'database.storage_bytes', 'products.count', 'staff.seats',
        'domains.custom', 'templates.premium', 'ads.platform_enabled',
        'exports.enabled', 'backups.frequency',
        'ai.assistants', 'ai.knowledge_bytes', 'ai.sources', 'ai.deployments', 'ai.monthly_credits', 'ai.models.advanced',
        'calendar.event_types', 'calendar.video', 'calendar.sync', 'calendar.api', 'calendar.payments',
        // New ones go at the end: the plan form counts on the order.
        'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'mcp.connect',
        'branding.remove', 'sites.count',
    ];

    /**
     * What the tool really looks at. Nothing reads the others yet, so they are not shown to buyers and cannot be sold as
     * an add-on.
     */
    public const WORKS = [
        'sites.count', 'products.count', 'storage.media_bytes', 'staff.seats',
        'ai.assistants', 'ai.storefront_chatbot', 'ai.monthly_credits', 'ai.deployments', 'ai.sources', 'ai.knowledge_bytes', 'ai.models.advanced', 'ai.admin_assistant',
        'calendar.event_types', 'calendar.sync', 'calendar.payments', 'calendar.video', 'calendar.api',
        'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'mcp.connect', 'branding.remove',
    ];

    /** Not sold one by one: credits are bought under AI usage, and the admin assistant belongs to the plan. */
    private const NOT_ALONE = ['ai.monthly_credits', 'ai.admin_assistant'];

    /** Added later: plan versions made before do not name them, and do not limit them. */
    public const LATER = ['sites.count', 'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'mcp.connect'];

    /** Units a limit can be counted in. */
    public const UNIT_SITES = 'sites';
    public const UNIT_BYTES = 'bytes';
    public const UNIT_PRODUCTS = 'products';
    public const UNIT_SEATS = 'seats';
    public const UNIT_DOMAINS = 'domains';
    public const UNIT_BACKUPS = 'backups';

    /** @var array<string, array{label: string, group: string, unit: ?string}> in display order */
    public const DEFINITIONS = [
        'ai.assistants' => ['label' => 'Active AI assistants', 'group' => 'AI limits', 'unit' => 'assistants'],
        'ai.knowledge_bytes' => ['label' => 'AI knowledge storage', 'group' => 'AI limits', 'unit' => self::UNIT_BYTES],
        'ai.sources' => ['label' => 'AI knowledge sources', 'group' => 'AI limits', 'unit' => 'sources'],
        'ai.deployments' => ['label' => 'AI deployments', 'group' => 'AI limits', 'unit' => 'deployments'],
        'ai.monthly_credits' => ['label' => 'Monthly AI credits', 'group' => 'AI limits', 'unit' => 'credits'],
        'ai.models.advanced' => ['label' => 'Advanced AI models', 'group' => 'AI limits', 'unit' => null],
        'calendar.event_types' => ['label' => 'Bookable meeting types', 'group' => 'Calendar', 'unit' => 'event_types'],
        'calendar.video' => ['label' => 'Video meeting minutes a month', 'group' => 'Calendar', 'unit' => 'minutes'],
        'calendar.sync' => ['label' => 'Google and Outlook calendar sync', 'group' => 'Calendar', 'unit' => null],
        'calendar.api' => ['label' => 'Booking API and webhooks', 'group' => 'Calendar', 'unit' => null],
        'calendar.payments' => ['label' => 'Paid bookings', 'group' => 'Calendar', 'unit' => null],
        'inventory.marketplaces' => ['label' => 'Marketplaces', 'group' => 'Inventory', 'unit' => 'marketplaces'],
        'inventory.orders' => ['label' => 'Marketplace orders a month', 'group' => 'Inventory', 'unit' => 'orders'],
        'inventory.places' => ['label' => 'Places to keep stock', 'group' => 'Inventory', 'unit' => 'places'],
        'inventory.purchases' => ['label' => 'Purchase orders', 'group' => 'Inventory', 'unit' => null],
        'site.ecommerce' => ['label' => 'Online store', 'group' => 'Site types', 'unit' => null],
        'site.dynamic_website' => ['label' => 'Business website', 'group' => 'Site types', 'unit' => null],
        'builder.visual_editor' => ['label' => 'Visual editor', 'group' => 'Builder', 'unit' => null],
        'builder.custom_sections' => ['label' => 'Custom sections', 'group' => 'Builder', 'unit' => null],
        'templates.premium' => ['label' => 'Premium templates', 'group' => 'Builder', 'unit' => null],
        'seo.basic' => ['label' => 'Basic SEO', 'group' => 'Search and analytics', 'unit' => null],
        'seo.advanced' => ['label' => 'Advanced SEO', 'group' => 'Search and analytics', 'unit' => null],
        'analytics.basic' => ['label' => 'Basic analytics', 'group' => 'Search and analytics', 'unit' => null],
        'analytics.advanced' => ['label' => 'Advanced analytics', 'group' => 'Search and analytics', 'unit' => null],
        'ai.content_generation' => ['label' => 'AI content writing', 'group' => 'AI', 'unit' => null],
        'ai.admin_assistant' => ['label' => 'AI admin assistant', 'group' => 'AI', 'unit' => null],
        'ai.storefront_chatbot' => ['label' => 'AI shop assistant', 'group' => 'AI', 'unit' => null],
        'mcp.connect' => ['label' => 'Connect AI', 'group' => 'AI', 'unit' => null],
        'branding.remove' => ['label' => 'No “Made with” in the footer', 'group' => 'Other', 'unit' => null],
        'sites.count' => ['label' => 'Sites', 'group' => 'Limits', 'unit' => self::UNIT_SITES],
        'storage.media_bytes' => ['label' => 'Media storage', 'group' => 'Limits', 'unit' => self::UNIT_BYTES],
        'database.storage_bytes' => ['label' => 'Database storage', 'group' => 'Limits', 'unit' => self::UNIT_BYTES],
        'products.count' => ['label' => 'Products', 'group' => 'Limits', 'unit' => self::UNIT_PRODUCTS],
        'staff.seats' => ['label' => 'Staff seats', 'group' => 'Limits', 'unit' => self::UNIT_SEATS],
        'domains.custom' => ['label' => 'Custom domains', 'group' => 'Limits', 'unit' => self::UNIT_DOMAINS],
        // The catalogue does not say per what period yet; the limit is a plain count.
        'backups.frequency' => ['label' => 'Backups', 'group' => 'Limits', 'unit' => self::UNIT_BACKUPS],
        'exports.enabled' => ['label' => 'Data exports', 'group' => 'Other', 'unit' => null],
        'ads.platform_enabled' => ['label' => 'Ads platform', 'group' => 'Other', 'unit' => null],
    ];

    public static function known(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    public static function label(string $key): string
    {
        return self::DEFINITIONS[$key]['label'] ?? $key;
    }

    public static function unit(string $key): ?string
    {
        return self::DEFINITIONS[$key]['unit'] ?? null;
    }

    public static function isMetered(string $key): bool
    {
        return self::unit($key) !== null;
    }

    /** @return array<string, list<string>> group label => keys, in display order */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::DEFINITIONS as $key => $definition) {
            $groups[$definition['group']][] = $key;
        }

        return $groups;
    }

    /** A limit in a table of plans, where the row says what is counted: "Yes", "No limit", "2 GB", "2,000". */
    public static function amount(string $key, ?int $limit): string
    {
        return match (true) {
            self::unit($key) === null => 'Yes',
            $limit === null => 'No limit',
            self::unit($key) === self::UNIT_BYTES => self::bytes($limit),
            default => number_format($limit),
        };
    }

    /** A feature with its limit as one line of a plan: "2,000 products", "Paid bookings". */
    public static function line(string $key, ?int $limit): string
    {
        [$one, $many, $any] = match ($key) {
            'sites.count' => ['site', 'sites', 'As many sites as you like'],
            'products.count' => ['product', 'products', 'As many products as you like'],
            'staff.seats' => ['person on the team', 'people on the team', 'As many people as you like'],
            'storage.media_bytes' => ['', '', 'Pictures without a limit'],
            'ai.monthly_credits' => ['AI credit a month', 'AI credits a month', 'AI credits without a limit'],
            'inventory.marketplaces' => ['marketplace', 'marketplaces', 'All marketplaces'],
            'calendar.event_types' => ['meeting type', 'meeting types', 'As many meeting types as you like'],
            'calendar.video' => ['video meeting minute a month', 'video meeting minutes a month', 'Video meetings without a limit'],
            default => ['', '', self::label($key)],
        };

        return match (true) {
            self::unit($key) === null || $limit === null => $any,
            self::unit($key) === self::UNIT_BYTES => self::bytes($limit).($key === 'storage.media_bytes' ? ' for pictures' : ' '.mb_strtolower(self::label($key))),
            $one === '' => self::label($key).': '.number_format($limit),
            default => number_format($limit).' '.($limit === 1 ? $one : $many),
        };
    }

    /** What an add-on can give. @return list<string> */
    public static function addable(): array
    {
        return array_values(array_diff(self::WORKS, self::NOT_ALONE));
    }

    /** The position of a key in KEYS, used as the stable form index for features[i]. */
    public static function index(string $key): int
    {
        return (int) array_search($key, self::KEYS, true);
    }

    /** A limit as people read it: "Unlimited", "2 GB", "100 products", "1 seat". */
    public static function formatLimit(string $key, ?int $limit): string
    {
        $unit = self::unit($key);
        if ($unit === null) {
            return 'On';
        }
        if ($limit === null) {
            return 'Unlimited';
        }
        if ($unit === self::UNIT_BYTES) {
            return self::bytes($limit);
        }
        $nouns = [
            self::UNIT_SITES => ['site', 'sites'], 'assistants' => ['assistant', 'assistants'], 'sources' => ['source', 'sources'],
            'deployments' => ['deployment', 'deployments'], 'credits' => ['credit', 'credits'],
            'event_types' => ['meeting type', 'meeting types'], 'minutes' => ['minute', 'minutes'],
            'marketplaces' => ['marketplace', 'marketplaces'], 'orders' => ['order', 'orders'], 'places' => ['place', 'places'],
            self::UNIT_PRODUCTS => ['product', 'products'], self::UNIT_SEATS => ['seat', 'seats'],
            self::UNIT_DOMAINS => ['domain', 'domains'], self::UNIT_BACKUPS => ['backup', 'backups'],
        ];
        [$one, $many] = $nouns[$unit];

        return number_format($limit).' '.($limit === 1 ? $one : $many);
    }

    /** A size as people write it ("2 GB", "250 mb") in bytes; anything else comes back as it was. */
    public static function bytesFrom(mixed $typed): mixed
    {
        if (! is_string($typed) || preg_match('/\A\s*(\d{1,6}(?:\.\d{1,3})?)\s*(KB|MB|GB|TB)\s*\z/i', $typed, $m) !== 1) {
            return $typed;
        }

        return (int) round((float) $m[1] * ['KB' => 1024, 'MB' => 1024 ** 2, 'GB' => 1024 ** 3, 'TB' => 1024 ** 4][strtoupper($m[2])]);
    }

    /** Bytes the way bytesFrom() reads them, without rounding anything away. */
    public static function bytesForInput(?int $bytes): string
    {
        if ($bytes === null) {
            return '';
        }
        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $suffix => $size) {
            if ($bytes >= $size && $bytes % $size === 0) {
                return intdiv($bytes, $size).' '.$suffix;
            }
        }

        return (string) $bytes;
    }

    /** Bytes in binary units: 1073741824 reads as "1 GB". */
    public static function bytes(int $bytes): string
    {
        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $suffix => $size) {
            if ($bytes >= $size) {
                $value = $bytes / $size;

                return (floor($value) == $value ? number_format($value) : number_format($value, 1)).' '.$suffix;
            }
        }

        return number_format($bytes).' bytes';
    }
}
