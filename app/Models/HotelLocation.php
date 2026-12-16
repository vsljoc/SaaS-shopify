<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotelLocation extends Model
{
    protected $connection = 'tenant';
    protected $fillable = ['name', 'slug', 'city', 'address', 'description', 'active'];
    protected $casts = ['active' => 'boolean'];

    public function rooms(): HasMany
    {
        return $this->hasMany(HotelRoomType::class);
    }
}
