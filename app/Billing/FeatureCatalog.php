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
    ];

    /** Units a limit can be counted in. */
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
        'calendar.video' => ['label' => 'Built-in video meetings', 'group' => 'Calendar', 'unit' => null],
        'calendar.sync' => ['label' => 'Google and Outlook calendar sync', 'group' => 'Calendar', 'unit' => null],
        'calendar.api' => ['label' => 'Booking API and webhooks', 'group' => 'Calendar', 'unit' => null],
        'calendar.payments' => ['label' => 'Paid bookings', 'group' => 'Calendar', 'unit' => null],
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
            'assistants' => ['assistant', 'assistants'], 'sources' => ['source', 'sources'],
            'deployments' => ['deployment', 'deployments'], 'credits' => ['credit', 'credits'],
            'event_types' => ['meeting type', 'meeting types'],
            self::UNIT_PRODUCTS => ['product', 'products'], self::UNIT_SEATS => ['seat', 'seats'],
            self::UNIT_DOMAINS => ['domain', 'domains'], self::UNIT_BACKUPS => ['backup', 'backups'],
        ];
        [$one, $many] = $nouns[$unit];

        return number_format($limit).' '.($limit === 1 ? $one : $many);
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
