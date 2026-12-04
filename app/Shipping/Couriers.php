<?php

declare(strict_types=1);

namespace App\Shipping;

/** Couriers an owner can name when shipping, with their tracking page when it takes the number. */
final class Couriers
{
    /** key => [label, tracking URL pattern with {number}, or null] */
    public const LIST = [
        'delhivery' => ['Delhivery', 'https://www.delhivery.com/track/package/{number}'],
        'bluedart' => ['Blue Dart', 'https://www.bluedart.com/web/guest/trackdartresultthirdparty?trackFor=0&trackNo={number}'],
        'dtdc' => ['DTDC', null],
        'ekart' => ['Ekart', 'https://ekartlogistics.com/shipmenttrack/{number}'],
        'xpressbees' => ['Xpressbees', 'https://www.xpressbees.com/shipment/tracking?awbNo={number}'],
        'shadowfax' => ['Shadowfax', null],
        'indiapost' => ['India Post', null],
        'other' => ['Other', null],
    ];

    /** For views: key => {label, url_pattern}. */
    public static function forViews(): array
    {
        $out = [];
        foreach (self::LIST as $key => [$label, $pattern]) {
            $out[$key] = ['label' => $label, 'url_pattern' => $pattern];
        }

        return $out;
    }

    public static function trackingUrl(string $key, string $number): ?string
    {
        $pattern = self::LIST[$key][1] ?? null;

        return $pattern !== null && $number !== '' ? str_replace('{number}', rawurlencode($number), $pattern) : null;
    }
}
