<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Most tests are not about plans and make as many sites, people and places as they need. Those that are take the
        // real allowance back with freeAllowance().
        config(['platform_billing.free' => array_map(static fn () => null, $this->freeAllowance()), 'platform_billing.free_tools' => [], 'platform_billing.free_credits' => 0]);
    }

    /** What is free without a plan, as config/platform_billing.php has it. @return array<string, ?int> */
    protected function freeAllowance(): array
    {
        return (require config_path('platform_billing.php'))['free'];
    }
}
