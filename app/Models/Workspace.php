<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workspace extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'owner_id', 'name'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
