<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotelRoomType extends Model
{
    protected $connection = 'tenant';
    protected $fillable = ['hotel_location_id', 'name', 'description', 'capacity', 'units', 'nightly_rate_minor', 'amenities', 'active'];
    protected $casts = ['amenities' => 'array', 'active' => 'boolean', 'capacity' => 'integer', 'units' => 'integer', 'nightly_rate_minor' => 'integer'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(HotelLocation::class, 'hotel_location_id');
    }
}
