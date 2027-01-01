<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\EbayNotices;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The address eBay tells us at that an account was closed (Platform → Marketplace access). It works with the inventory switched off too. */
final class EbayAccountDeletionController extends Controller
{
    public static function address(): string
    {
        return route('marketplaces.ebay.deletion');
    }

    public function __invoke(Request $r, EbayNotices $notices, MarketplaceApps $apps): JsonResponse|Response
    {
        if ($r->isMethodSafe()) {
            $code = $r->query('challenge_code');
            if (! is_string($code) || $code === '' || strlen($code) > 500) {
                return response('', 400);
            }

            return response()->json(['challengeResponse' => $notices->answer($code, self::address())]);
        }
        $body = $r->getContent();
        try {
            // Without our keys we cannot check who is asking. eBay tries again later.
            $status = ! $apps->ready('ebay') ? 503 : (strlen($body) <= 20000 && $notices->genuine($body, (string) $r->header('X-EBAY-SIGNATURE')) ? 204 : 412);
        } catch (ConnectorFailed) {
            $status = 503;
        }
        if ($status !== 204) {
            return response('', $status);
        }
        $notice = json_decode($body, true);
        if (($notice['metadata']['topic'] ?? null) === EbayNotices::TOPIC) {
            $about = $notice['notification']['data'] ?? [];
            $notices->forget((string) ($about['userId'] ?? ''), (string) ($about['username'] ?? ''));
        }

        return response()->noContent();
    }
}
