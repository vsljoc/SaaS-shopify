<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * The marketplaces a seller can connect to the shared stock. Each has its own switch in ToolCatalog,
 * "inventory.<kind>" (tests/Unit/MarketplaceCatalogTest checks that both lists agree).
 *
 *  by      "api": connected directly with the seller's own keys; "signin": connected directly, the seller signs in at the
 *          marketplace and our own app there does the work (both need a class in Services/Inventory/Connectors);
 *          "file": by Excel or CSV file. Until our app is set up, "signin" works by file too (MarketplaceApps::ready).
 *  app     an "api" one that can also be connected through an app of ours, once that is set up (MarketplaceApps)
 *  about   one line under its name
 *  every   minutes between two looks for new orders
 *  steps   how the seller gets the keys
 *  notice  words the marketplace wants to see wherever it is used
 *  fields  what the seller enters: name => label, type (text, password, select), hint, rules
 */
final class MarketplaceCatalog
{
    private const LIST = [
        'amazon' => [
            'label' => 'Amazon', 'by' => 'api', 'approved_only' => true, 'every' => 5, 'about' => 'Items you ship yourself. Stock held by Amazon (FBA) is left alone.',
            'steps' => [
                'In Seller Central open Apps and Services → Develop Apps and register as a private developer. Choose the roles for listings and orders.',
                'Create a private app, then press "Authorize app" to get a refresh token.',
                'Copy the client ID and secret from "LWA credentials". Your seller ID is in Account info → Merchant token.',
            ],
            'fields' => [
                'store' => ['label' => 'Amazon store', 'type' => 'select', 'options' => 'amazon'],
                'seller_id' => ['label' => 'Seller ID (merchant token)', 'type' => 'text', 'rules' => ['regex:/^[A-Z0-9]{8,20}$/']],
                'client_id' => ['label' => 'Client ID', 'type' => 'text', 'rules' => ['max:200']],
                'client_secret' => ['label' => 'Client secret', 'type' => 'password', 'rules' => ['max:300']],
                'refresh_token' => ['label' => 'Refresh token', 'type' => 'password', 'rules' => ['max:2000']],
            ],
        ],
        'flipkart' => [
            'label' => 'Flipkart', 'by' => 'api', 'approved_only' => true, 'every' => 5, 'about' => 'Items you ship yourself.',
            'steps' => [
                'In the Flipkart Seller Dashboard open Manage Profile → Developer Access.',
                'Press "Create New Access", give it a name and submit.',
                'Copy the application ID and the application secret.',
            ],
            'fields' => [
                'client_id' => ['label' => 'Application ID', 'type' => 'text', 'rules' => ['max:200']],
                'client_secret' => ['label' => 'Application secret', 'type' => 'password', 'rules' => ['max:300']],
                'location_id' => ['label' => 'Location ID', 'type' => 'text', 'optional' => true, 'hint' => 'Only if you ship from more than one place. Empty = the location each listing already has.', 'rules' => ['max:80']],
            ],
        ],
        'shopify' => [
            'label' => 'Shopify', 'by' => 'api', 'app' => true, 'every' => 5, 'about' => 'A Shopify store of yours.',
            'steps' => [
                'In Shopify\'s Dev Dashboard, in the same organisation as your store, create an app.',
                'Give it these scopes: read_products, write_products, read_inventory, write_inventory, read_locations, read_orders. Press Release, then install the app on your store.',
                'Copy the client ID and secret. Have an older admin app? Enter its token (shpat_…) instead.',
            ],
            'fields' => [
                'shop' => ['label' => 'Store address', 'type' => 'text', 'hint' => 'For example my-shop.myshopify.com', 'rules' => ['regex:/^[a-z0-9][a-z0-9-]{0,80}\.myshopify\.com$/i']],
                'client_id' => ['label' => 'Client ID', 'type' => 'text', 'rules' => ['max:200', 'required_without:admin_token'], 'optional' => true],
                'client_secret' => ['label' => 'Client secret', 'type' => 'password', 'rules' => ['max:300', 'required_without:admin_token'], 'optional' => true],
                'admin_token' => ['label' => 'Or an admin token', 'type' => 'password', 'hint' => 'Only for apps made in the Shopify admin before.', 'rules' => ['max:300'], 'optional' => true],
            ],
        ],
        'woocommerce' => [
            'label' => 'WooCommerce', 'by' => 'api', 'every' => 5, 'about' => 'A WordPress shop of yours.',
            'steps' => [
                'In WordPress open WooCommerce → Settings → Advanced → REST API and press "Add key".',
                'Choose Read/Write and press "Generate API key".',
                'Copy the consumer key and the consumer secret.',
            ],
            'fields' => [
                'url' => ['label' => 'Shop address', 'type' => 'text', 'hint' => 'For example https://my-shop.com', 'rules' => ['max:300', 'starts_with:https://']],
                'client_id' => ['label' => 'Consumer key', 'type' => 'text', 'rules' => ['max:200', 'starts_with:ck_']],
                'client_secret' => ['label' => 'Consumer secret', 'type' => 'password', 'rules' => ['max:300', 'starts_with:cs_']],
            ],
        ],
        'meesho' => ['label' => 'Meesho', 'by' => 'file'],
        'myntra' => ['label' => 'Myntra', 'by' => 'file'],
        'ajio' => ['label' => 'AJIO', 'by' => 'file'],
        'nykaa' => ['label' => 'Nykaa', 'by' => 'file'],
        'snapdeal' => ['label' => 'Snapdeal', 'by' => 'file'],
        'jiomart' => ['label' => 'JioMart', 'by' => 'file'],
        'tatacliq' => ['label' => 'Tata CLiQ', 'by' => 'file'],
        'ebay' => ['label' => 'eBay', 'by' => 'signin', 'every' => 5, 'about' => 'Your listings with a fixed price. Auctions are left alone.'],
        // Etsy counts the questions of all our sellers together, so it is asked less often.
        'etsy' => ['label' => 'Etsy', 'by' => 'signin', 'every' => 10, 'about' => 'Your physical listings, with their variations.',
            'notice' => 'The term \'Etsy\' is a trademark of Etsy, Inc. This application uses the Etsy API but is not endorsed or certified by Etsy, Inc.'],
        'walmart' => ['label' => 'Walmart', 'by' => 'signin', 'every' => 5, 'about' => 'Walmart.com in the US. Items you ship yourself; stock held by Walmart (WFS) is left alone.'],
        'other' => ['label' => 'Another marketplace or shop', 'by' => 'file'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::LIST;
    }

    public static function find(string $kind): ?array
    {
        return self::LIST[$kind] ?? null;
    }

    /** @return list<string> marketplaces that work with files */
    public static function byFile(): array
    {
        return array_keys(array_filter(self::LIST, static fn (array $m): bool => $m['by'] === 'file'));
    }

    /** @return list<string> marketplaces where the seller signs in */
    public static function bySignIn(): array
    {
        return array_keys(array_filter(self::LIST, static fn (array $m): bool => $m['by'] === 'signin'));
    }

    /** @return list<string> marketplaces where an app of ours can do the work */
    public static function withOurApp(): array
    {
        return array_keys(array_filter(self::LIST, static fn (array $m): bool => $m['by'] === 'signin' || ($m['app'] ?? false)));
    }

    /**
     * What has to be approved before customers may use it (checked 1 January 2027, design/notes/INVENTORY_PLAN.md):
     * "none" nothing, "later" it works in a simpler way until our app is approved, "first" nothing is allowed before that.
     */
    public static function approval(string $kind): string
    {
        return match (true) {
            self::LIST[$kind]['approved_only'] ?? false => 'first',
            in_array($kind, self::withOurApp(), true) => 'later',
            default => 'none',
        };
    }

    /** @return array<string, string> choices of a select field */
    public static function options(string $name): array
    {
        return $name === 'amazon' ? array_map(static fn (array $store): string => $store[2], config('inventory.amazon.stores')) : [];
    }
}
