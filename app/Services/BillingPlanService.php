<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\FeatureCatalog;
use App\Models\BillingPlan;
use App\Models\User;
use App\Repositories\BillingPlanRepository;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class BillingPlanService
{
    public function __construct(private readonly BillingPlanRepository $plans) {}

    public function list(User $actor): Collection
    {
        abort_unless($actor->can('manage-billing-catalog'), 403);

        return $this->plans->list();
    }

    public function create(User $actor, array $data): BillingPlan
    {
        abort_unless($actor->can('manage-billing-catalog'), 403);
        $keys = array_column($data['features'], 'key');
        if (count($keys) !== count(FeatureCatalog::KEYS)
            || array_diff($keys, FeatureCatalog::KEYS)
            || count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException('Invalid feature catalog.');
        }

        return $this->plans->create($data);
    }
}
