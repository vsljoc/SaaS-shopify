<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\FeatureCatalog;
use App\Models\User;
use App\Models\Workspace;
use App\Repositories\BillingRepository;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class BillingAdminService
{
    public function __construct(private readonly BillingRepository $billing) {}

    public function addOverride(User $actor, Workspace $workspace, string $feature,
        bool $enabled, ?int $limit, CarbonInterface $expiresAt, string $reason): void
    {
        abort_unless($actor->isSuperAdmin() && $actor->hasVerifiedEmail(), 403);
        if (! FeatureCatalog::known($feature) || ($limit !== null && $limit < 0)
            || $expiresAt->lessThanOrEqualTo(now()) || $expiresAt->greaterThan(now()->addYear())
            || strlen(trim($reason)) < 10 || strlen($reason) > 2000) {
            throw new InvalidArgumentException('Invalid billing override.');
        }

        $this->billing->recordOverride($actor, $workspace, $feature,
            $enabled, $limit, $expiresAt, trim($reason));
    }
}
