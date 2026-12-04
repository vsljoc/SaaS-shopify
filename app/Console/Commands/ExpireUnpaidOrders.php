<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Payments\PaymentService;
use App\Support\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Cancels online orders still unpaid after an hour and puts their items back on sale
 * (design/notes/PAYMENTS.md §3). Runs every 10 minutes from the scheduler.
 */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid {--minutes=60 : How long an online order may wait for its payment}';

    protected $description = 'Cancel online orders that were never paid and restock them';

    public function handle(PaymentService $payments): int
    {
        $minutes = max(15, (int) $this->option('minutes'));
        $cancelled = 0;
        foreach (Tenant::query()->where('status', 'active')->where('site_type', 'ecommerce')->get() as $site) {
            try {
                $cancelled += TenantScope::run($site, function () use ($payments, $minutes): int {
                    if (! Schema::connection('tenant')->hasColumn('orders', 'payment_provider')) {
                        return 0; // not migrated yet (sites:migrate)
                    }
                    $count = 0;
                    $orders = Order::query()->whereIn('payment_method', Order::ONLINE_METHODS)
                        ->where('payment_status', '!=', Order::PAYMENT_PAID)->where('status', Order::STATUS_PENDING)
                        ->where('created_at', '<', now()->subMinutes($minutes))->orderBy('id')->limit(500)->get();
                    foreach ($orders as $order) {
                        $payments->cancelUnpaid($order, 'Cancelled: not paid within '.$minutes.' minutes');
                        $count++;
                    }

                    return $count;
                });
            } catch (Throwable $failure) {
                Log::warning('Unpaid orders could not be expired', ['tenant_id' => $site->id, 'exception_type' => $failure::class]);
            }
        }
        $this->info("Cancelled $cancelled unpaid orders.");

        return self::SUCCESS;
    }
}
