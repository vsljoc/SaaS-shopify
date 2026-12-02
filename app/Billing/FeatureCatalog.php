<?php

declare(strict_types=1);

namespace App\Billing;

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
    ];

    public static function known(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }
}
