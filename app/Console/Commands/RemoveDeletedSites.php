<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SiteLifecycle;
use Illuminate\Console\Command;

class RemoveDeletedSites extends Command
{
    protected $signature = 'sites:remove-deleted';

    protected $description = 'Remove sites for good that their owners deleted more than 30 days ago';

    public function handle(SiteLifecycle $life): int
    {
        $gone = $life->purgeDue();
        $this->info($gone === [] ? 'Nothing to remove.' : 'Removed: '.implode(', ', $gone));

        return self::SUCCESS;
    }
}
