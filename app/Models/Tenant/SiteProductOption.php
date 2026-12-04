<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/**
 * A product option such as Colour or Size. `values` = [{"label":"Indigo","swatch":"#2e3a5c"}];
 * swatch is an optional #rrggbb shown as a colour dot.
 */
class SiteProductOption extends Model
{
    public const MAX_OPTIONS = 3;
    public const MAX_VALUES = 30;

    protected $connection = 'tenant';
    protected $table = 'site_product_options';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['product_id', 'name', 'position', 'values'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'position' => 'integer', 'values' => 'array'];
    }
}
