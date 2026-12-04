<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Repositories\PlatformSettingsRepository;
use App\Repositories\StoreSettingsRepository;
use App\Shipping\IndianStates;
use App\Shipping\PlatformShipping;
use App\Shipping\ShippingSettings;
use App\Support\CartLine;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Prices a cart (design/notes/PAYMENTS.md §2): subtotal + shipping (the owner's rules, or the
 * Studio rate card) + the cash-on-delivery fee when paying cash = total. Call inside the store's
 * tenant context. Settings can be passed in (tests, admin previews); otherwise they are read once.
 */
class QuoteCalculator
{
    /** Weight used for a product with no shipping weight. */
    public const DEFAULT_GRAMS = 500;

    private ?array $shipping = null;

    private ?array $cod = null;

    private ?array $platform = null;

    public function __construct(
        private readonly StoreSettingsRepository $settings,
        private readonly PlatformSettingsRepository $platformSettings,
    ) {}

    /** @param Collection<int, CartLine>|array<int, CartLine> $lines */
    public function quote(Collection|array $lines, ?string $state, ?string $pincode, ?string $method): Quote
    {
        $lines = collect($lines);
        $shipping = $this->shipping();
        $cod = $this->cod();
        $subtotal = (int) $lines->sum(fn (CartLine $line): int => $line->totalMinor());
        $grams = (int) $lines->sum(fn (CartLine $line): int => (int) $line->item->quantity * max(1, (int) ($line->product?->weight_grams ?: self::DEFAULT_GRAMS)));
        $state = IndianStates::canonical($state);
        $pincode = ShippingSettings::pincode($pincode);

        $problem = null;
        if ($pincode !== null && ! $this->serves($shipping, $pincode)) {
            $problem = "We don't deliver to $pincode yet.";
        }

        if ($shipping['mode'] === 'platform') {
            $card = $this->platform();
            $freeOver = $card['free_over_minor'];
            $sameState = $state !== null && $shipping['origin_state'] !== null && $state === $shipping['origin_state'];
            $base = $sameState ? $card['within_state_minor'] : $card['rest_of_india_minor'];
            $cost = $base + $this->extraWeight($grams, 500, $card['extra_per_500g_minor']);
            $codFeeRate = $card['cod_fee_minor'];
            $eta = $card['eta'];
            $label = 'Shipping';
        } else {
            $rates = $shipping['rates'];
            $freeOver = $rates['free_over_minor'];
            $cost = $rates['type'] === 'weight' ? $this->byWeight($grams, $rates) : $rates['flat_minor'];
            foreach ($rates['state_extra'] as $extra) {
                if ($extra['state'] === $state) {
                    $cost += $extra['minor'];
                }
            }
            $codFeeRate = $cod['fee_minor'];
            $eta = $shipping['eta'];
            $label = 'Shipping';
        }
        if ($lines->isEmpty() || ($freeOver !== null && $subtotal >= $freeOver)) {
            $cost = 0;
        }

        $codReason = match (true) {
            ! $cod['enabled'] => 'Cash on delivery is not offered by this store.',
            $problem !== null => $problem,
            $cod['max_order_minor'] !== null && $subtotal + $cost > $cod['max_order_minor'] => 'Cash on delivery is available on orders up to '.Money::format($cod['max_order_minor']).'.',
            default => null,
        };
        $codFee = $method === 'cod' && $codReason === null ? $codFeeRate : 0;

        return new Quote(
            subtotal: $subtotal,
            shipping: $cost,
            shippingLabel: $label,
            codFee: $codFee,
            total: $subtotal + $cost + $codFee,
            eta: $eta,
            deliverable: $problem === null,
            problem: $problem,
            codAvailable: $codReason === null,
            codReason: $codReason,
            mode: $shipping['mode'],
            weightGrams: $grams,
        );
    }

    public function shipping(): array
    {
        return $this->shipping ??= ShippingSettings::normalise($this->settings->readCurrentTenant(ShippingSettings::KEY));
    }

    public function cod(): array
    {
        return $this->cod ??= ShippingSettings::normaliseCod($this->settings->readCurrentTenant(ShippingSettings::COD_KEY) ?: null);
    }

    public function platform(): array
    {
        return $this->platform ??= PlatformShipping::normalise($this->platformSettings->read(PlatformShipping::KEY));
    }

    /** For tests and previews: use these documents instead of reading them. */
    public function using(?array $shipping = null, ?array $cod = null, ?array $platform = null): self
    {
        $this->shipping = $shipping !== null ? ShippingSettings::normalise($shipping) : $this->shipping;
        $this->cod = $cod !== null ? ShippingSettings::normaliseCod($cod) : $this->cod;
        $this->platform = $platform !== null ? PlatformShipping::normalise($platform) : $this->platform;

        return $this;
    }

    private function serves(array $shipping, string $pincode): bool
    {
        $list = $shipping['pincodes']['list'];

        return match ($shipping['pincodes']['mode']) {
            'only' => ShippingSettings::pincodeMatches($pincode, $list),
            'except' => ! ShippingSettings::pincodeMatches($pincode, $list),
            default => true,
        };
    }

    private function byWeight(int $grams, array $rates): int
    {
        $slabs = $rates['slabs'];
        if ($slabs === []) {
            return $rates['flat_minor'];
        }
        foreach ($slabs as $slab) {
            if ($grams <= $slab['up_to_grams']) {
                return $slab['minor'];
            }
        }
        $last = $slabs[array_key_last($slabs)];

        return $last['minor'] + $this->extraWeight($grams, $last['up_to_grams'], $rates['extra_per_500g_minor']);
    }

    /** Charge per started 500 g above $included grams. */
    private function extraWeight(int $grams, int $included, int $per500): int
    {
        return $grams > $included ? (int) ceil(($grams - $included) / 500) * $per500 : 0;
    }
}
