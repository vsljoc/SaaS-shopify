<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\FollowCourier;
use App\Models\Shipping\CourierAccount;
use App\Shipping\ParcelStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "There is news about this parcel" from a courier. Nothing in the message is believed: it only makes us ask the courier
 * sooner, and only about parcels of the account whose secret address was used.
 */
final class ParcelWebhookController extends Controller
{
    public function __invoke(Request $request, string $key): JsonResponse
    {
        $account = CourierAccount::query()->connected()->where('hook_key', $key)->first() ?? abort(404);
        $numbers = [];
        $said = $request->all();
        foreach (array_slice(array_is_list($said) ? $said : [$said], 0, 50) as $one) {
            foreach (is_array($one) ? [$one['awb'] ?? null, $one['awb_number'] ?? null, $one['AWB'] ?? null, data_get($one, 'Shipment.AWB')] : [] as $awb) {
                is_scalar($awb) && $awb !== '' && $numbers[] = mb_substr((string) $awb, 0, 60);
            }
        }
        if ($numbers !== [] && $account->parcels()->whereIn('awb', $numbers)->whereIn('state', ParcelStates::MOVING)->update(['next_at' => now()]) > 0) {
            FollowCourier::dispatch($account->id);
        }

        return response()->json(['ok' => true]);
    }
}
