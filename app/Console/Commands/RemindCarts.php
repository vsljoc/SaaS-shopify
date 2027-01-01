<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\StoreCustomers;
use App\Services\ToolSwitches;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemindCarts extends Command
{
    protected $signature = 'carts:remind';

    protected $description = 'Email shoppers about a cart they left, in stores that switched this on';

    public function handle(StoreCustomers $customers, ToolSwitches $tools): int
    {
        $sent = 0;
        foreach ($tools->on('orders.checkout') && $tools->on('customers.carts') ? Tenant::query()->where('status', 'active')->where('site_type', 'ecommerce')->get() : [] as $site) {
            try {
                $sent += $customers->remindDue($site);
            } catch (Throwable $failure) {
                Log::warning('Cart reminders could not be sent', ['tenant_id' => $site->id, 'exception_type' => $failure::class]);
            }
        }
        $this->info("Sent $sent reminders.");

        return self::SUCCESS;
    }
}
