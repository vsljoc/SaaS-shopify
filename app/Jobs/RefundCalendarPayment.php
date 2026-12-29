<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Calendar\BookingPayment;
use App\Services\Calendar\Payments\PaidBookings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** A full refund on the workspace's payment account. The provider call is idempotent, so retries are safe. */
class RefundCalendarPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public int $timeout = 60;

    public function __construct(public readonly int $paymentId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cal-refund-'.$this->paymentId))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(PaidBookings $payments): void
    {
        $payments->refund($this->paymentId);
    }

    public function failed(?\Throwable $e): void
    {
        $payment = BookingPayment::query()->find($this->paymentId);
        if ($payment) {
            app(PaidBookings::class)->refundFailed($payment, $e ? $e->getMessage() : 'The refund could not be made.');
        }
    }
}
