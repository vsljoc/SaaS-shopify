<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\FeatureCatalog;
use App\Models\BillingPlan;
use App\Models\User;
use App\Repositories\BillingPlanRepository;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/** What the platform owner does with plans. */
class BillingPlanService
{
    public function __construct(private readonly BillingPlanRepository $plans) {}

    public function list(User $actor): Collection
    {
        $this->may($actor);

        return $this->plans->list();
    }

    /** @return array<string, int> plan version => sites that have it now */
    public function customers(User $actor): array
    {
        $this->may($actor);

        return $this->plans->customers();
    }

    public function create(User $actor, array $data): BillingPlan
    {
        $this->may($actor);
        $this->whole($data);

        return $this->plans->create($data);
    }

    /** @return array{0: BillingPlan, 1: bool} the plan, and whether that is a new version */
    public function update(User $actor, BillingPlan $plan, array $data): array
    {
        $this->may($actor);
        $this->whole($data);

        return $this->plans->update($plan, $data);
    }

    public function copy(User $actor, BillingPlan $plan): BillingPlan
    {
        $this->may($actor);

        return $this->plans->copy($plan);
    }

    public function setActive(User $actor, BillingPlan $plan, bool $on): void
    {
        $this->may($actor);
        $this->plans->setActive($plan, $on);
    }

    /** Returns how many sites still have it; then nothing was deleted. */
    public function delete(User $actor, BillingPlan $plan): int
    {
        $this->may($actor);

        return $this->plans->delete($plan);
    }

    private function may(User $actor): void
    {
        abort_unless($actor->can('manage-billing-catalog'), 403);
    }

    private function whole(array $data): void
    {
        $keys = array_column($data['features'], 'key');
        if (count($keys) !== count(FeatureCatalog::KEYS)
            || array_diff($keys, FeatureCatalog::KEYS)
            || count(array_unique($keys)) !== count($keys)) {
            throw new InvalidArgumentException('Invalid feature catalog.');
        }
    }
}
