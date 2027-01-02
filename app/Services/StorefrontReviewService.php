<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Review;
use App\Repositories\ReviewRepository;
use App\Repositories\StorefrontOrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Shopper reviews: written from a delivered order, once per product per customer, for a product
 * that is in that order. Reviews are published straight away (is_approved defaults to true).
 */
class StorefrontReviewService
{
    /** Orders reach a reviewable state once delivered (a later return keeps it reviewable). */
    public const REVIEWABLE_STATUSES = [Order::STATUS_DELIVERED, Order::STATUS_RETURNED];

    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly StorefrontOrderRepository $orders,
    ) {}

    /** @return array{reviews: Collection, count: int, average: float} */
    public function forProduct(int $productId): array
    {
        return ['reviews' => $this->reviews->approvedForProduct($productId)] + $this->reviews->summaryForProduct($productId);
    }

    public function canReview(Order $order): bool
    {
        return in_array($order->status, self::REVIEWABLE_STATUSES, true);
    }

    /** @return array<int, int> product_id => rating already given by this customer */
    public function ratingsFor(Customer $customer, Order $order): array
    {
        return $this->reviews->ratingsByCustomer($customer->id, $order->items->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @param  array{product_id: int|string, rating: int|string, title?: ?string, body?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function submit(Customer $customer, Order $order, array $data): Review
    {
        $productId = (int) $data['product_id'];

        if (! $this->canReview($order)) {
            throw ValidationException::withMessages(['review' => 'You can review pieces once this order has been delivered.']);
        }
        if (! $this->orders->orderContainsProduct($order, $productId)) {
            throw ValidationException::withMessages(['product_id' => 'You can only review pieces from this order.']);
        }
        if ($this->reviews->existsFor($customer->id, $productId)) {
            throw ValidationException::withMessages(['review' => "You've already reviewed this piece. Each piece can be reviewed once."]);
        }

        try {
            $review = $this->reviews->create([
                'product_id' => $productId,
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'rating' => (int) $data['rating'],
                'title' => $data['title'] ?? null,
                'body' => $data['body'] ?? null,
                'is_verified_purchase' => true,
            ]);
            if (($store = tenancy()->tenant) !== null) {
                \App\Services\Push\Alerts::site((string) $store->getTenantKey(), 'customers', $data['rating'].' of 5 stars at '.$store->store_name, trim($customer->name.': '.(($data['title'] ?? null) ?: ($data['body'] ?? '')), ': '),
                    \App\Services\Push\Alerts::path('admin.orders.show', ['tenantId' => $store->getTenantKey(), 'orderId' => $order->id]), 'review-'.$store->getTenantKey().'-'.$review->id);
            }

            return $review;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['review' => "You've already reviewed this piece. Each piece can be reviewed once."]);
        }
    }
}
