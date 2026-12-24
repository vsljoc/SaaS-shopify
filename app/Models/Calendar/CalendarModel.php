<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use Illuminate\Database\Eloquent\Model;

/** Calendar data is workspace-wide and lives on the central connection, next to users and billing. */
abstract class CalendarModel extends Model
{
    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
