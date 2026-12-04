<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant\Review;
use Illuminate\Database\Eloquent\Collection;

/** Product reviews in the current tenant's store. */
class ReviewRepository
{
    public function approvedForProduct(int $productId, int $limit = 10): Collection
    {
        return Review::query()
            ->where('product_id', $productId)
            ->where('is_approved', true)
            ->with('customer:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** @return array{count: int, average: float} */
    public function summaryForProduct(int $productId): array
    {
        $row = Review::query()
            ->where('product_id', $productId)
            ->where('is_approved', true)
            ->selectRaw('count(*) as review_count, avg(rating) as average_rating')
            ->first();

        return ['count' => (int) ($row->review_count ?? 0), 'average' => round((float) ($row->average_rating ?? 0), 1)];
    }

    /** @return array<int, int> product_id => rating, for the customer's reviews of these products */
    public function ratingsByCustomer(int $customerId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return Review::query()
            ->where('customer_id', $customerId)
            ->whereIn('product_id', $productIds)
            ->pluck('rating', 'product_id')
            ->map(fn ($rating): int => (int) $rating)
            ->all();
    }

    public function existsFor(int $customerId, int $productId): bool
    {
        return Review::query()->where('customer_id', $customerId)->where('product_id', $productId)->exists();
    }

    public function create(array $attributes): Review
    {
        return Review::create($attributes);
    }
}
