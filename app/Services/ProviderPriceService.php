<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillingProviderPrice;
use App\Models\User;
use App\Repositories\ProviderPriceRepository;
use Illuminate\Validation\ValidationException;

class ProviderPriceService
{
    public function __construct(private readonly ProviderPriceRepository $prices) {}

    public function add(User $actor, string $planId, string $currency,
        string $interval, string $providerPriceId): BillingProviderPrice
    {
        abort_unless($actor->can('manage-billing-catalog'), 403);
        if (! in_array($interval, ['monthly', 'annual'], true)
            || ! in_array($currency, ['INR', 'USD'], true)) {
            throw ValidationException::withMessages(['price' => 'Unsupported billing price.']);
        }
        $provider = $currency === 'INR' ? 'razorpay' : 'stripe';
        $prefix = $provider === 'razorpay' ? 'plan_' : 'price_';
        if (! preg_match('/\A'.preg_quote($prefix, '/').'[A-Za-z0-9]{4,110}\z/', $providerPriceId)) {
            throw ValidationException::withMessages(['price' => 'Invalid provider price identifier.']);
        }

        return $this->prices->add($planId, $currency, $interval, $provider, $providerPriceId);
    }
}
