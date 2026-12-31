<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Model;

/** The shared stock belongs to a workspace and lives on the central connection, next to users and sites. */
abstract class InventoryModel extends Model
{
    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
