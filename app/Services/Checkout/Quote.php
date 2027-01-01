<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Support\Money;

/** What a cart costs for one address and payment method (design/notes/PAYMENTS.md §2). */
final class Quote
{
    public function __construct(
        public readonly int $subtotal,
        public readonly int $shipping,
        public readonly string $shippingLabel,
        public readonly int $codFee,
        public readonly int $total,
        public readonly string $eta,
        public readonly bool $deliverable,
        public readonly ?string $problem,
        public readonly bool $codAvailable,
        public readonly ?string $codReason,
        public readonly string $mode,
        public readonly int $weightGrams,
        public readonly int $discount = 0,
        public readonly ?\App\Models\Tenant\Coupon $coupon = null,
        public readonly ?string $couponProblem = null,
        /** GST inside the total, and per line (by the id of the cart item); null when the store does not charge GST. */
        public readonly ?int $tax = null,
        public readonly array $taxLines = [],
    ) {}

    public function toArray(): array
    {
        return [
            'subtotal' => $this->subtotal, 'subtotal_text' => Money::format($this->subtotal),
            'shipping' => $this->shipping, 'shipping_text' => $this->shipping === 0 ? 'Free' : Money::format($this->shipping),
            'shipping_label' => $this->shippingLabel,
            'cod_fee' => $this->codFee, 'cod_fee_text' => Money::format($this->codFee),
            'total' => $this->total, 'total_text' => Money::format($this->total),
            'discount' => $this->discount, 'discount_text' => '−'.Money::format($this->discount), 'coupon' => $this->coupon?->code,
            'coupon_text' => $this->coupon?->gives(), 'coupon_problem' => $this->couponProblem,
            'tax' => $this->tax, 'tax_text' => $this->tax ? Money::format($this->tax) : null,
            'eta' => $this->eta,
            'deliverable' => $this->deliverable, 'problem' => $this->problem,
            'cod' => ['available' => $this->codAvailable, 'reason' => $this->codReason],
        ];
    }
}
