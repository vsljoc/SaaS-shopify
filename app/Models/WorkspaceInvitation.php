<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceInvitation extends Model
{
    protected $fillable = ['workspace_id', 'tenant_id', 'invited_by', 'email', 'role', 'token_hash', 'expires_at', 'accepted_at'];
    protected $casts = ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
