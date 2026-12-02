<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteProduct extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_products';
    protected $fillable = ['slug', 'name', 'description', 'price_minor', 'currency', 'stock_quantity', 'status', 'image_path'];
    protected $casts = ['price_minor' => 'integer', 'stock_quantity' => 'integer'];
}
