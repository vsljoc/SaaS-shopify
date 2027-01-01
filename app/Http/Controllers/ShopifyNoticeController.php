<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Inventory\MarketplaceApps;
use App\Services\Inventory\ShopifyNotices;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The address Shopify sends its notices to: three about privacy, which every public app has to answer, and one when the
 * app is removed from a store. It works with the inventory switched off too. Shopify waits five seconds for the answer,
 * so the work itself is done by a job.
 */
final class ShopifyNoticeController extends Controller
{
    public static function address(): string
    {
        return route('marketplaces.shopify.notices');
    }

    public function __invoke(Request $r, ShopifyNotices $notices, MarketplaceApps $apps): Response
    {
        if (! $apps->ready('shopify')) {
            return response('', 503); // Without our secret nobody can be checked. Shopify sends it again.
        }
        $body = $r->getContent();
        $notice = $notices->genuine($body, (string) $r->header('X-Shopify-Hmac-Sha256')) ? json_decode($body, true) : null;
        if (! is_array($notice)) {
            return response('', 401);
        }
        $notices->take((string) $r->header('X-Shopify-Topic'), $notice, (string) $r->header('X-Shopify-Webhook-Id'));

        return response('', 200);
    }
}
