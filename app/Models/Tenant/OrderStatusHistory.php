<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusHistory extends Model
{
    public $timestamps = false;

    protected $table = 'order_status_history';

    /** Same as the PostgreSQL grammar's format; set here so dates still cast after tenancy ends (admin views render on the central connection). */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['order_id', 'status', 'note', 'changed_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
