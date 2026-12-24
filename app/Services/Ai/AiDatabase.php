<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

trait AiDatabase
{
    public function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
