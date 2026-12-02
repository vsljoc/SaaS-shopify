<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingProviderPrice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProviderPriceRepository
{
    public function add(string $planId, string $currency, string $interval,
        string $provider, string $providerPriceId): BillingProviderPrice
    {
        $price = DB::connection(config('tenancy.database.central_connection'))
            ->table('billing_plan_prices')->where('plan_id', $planId)
            ->where('currency', $currency)->where('interval', $interval)->value('amount_minor');
        if ($price === null || (int) $price < 1) {
            throw ValidationException::withMessages(['price' => 'A positive catalog price is required.']);
        }

        try {
            return BillingProviderPrice::create([
                'plan_id' => $planId,
                'currency' => $currency,
                'interval' => $interval,
                'provider' => $provider,
                'provider_price_id' => $providerPriceId,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['price' => 'This provider price mapping already exists.']);
        }
    }
}
