<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotelBooking extends Model
{
    protected $connection = 'tenant';
    protected $fillable = ['code', 'hotel_room_type_id', 'check_in', 'check_out', 'guests', 'guest_name', 'guest_email', 'status', 'total_minor', 'decided_at', 'decision_notified_at'];
    protected $casts = ['check_in' => 'date', 'check_out' => 'date', 'decided_at' => 'datetime', 'decision_notified_at' => 'datetime', 'guests' => 'integer', 'total_minor' => 'integer'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'hotel_room_type_id');
    }
}
