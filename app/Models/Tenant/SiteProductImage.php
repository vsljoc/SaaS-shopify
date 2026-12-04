<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One picture in a product's gallery, pointing at the media library. */
class SiteProductImage extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_product_images';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['product_id', 'media_id', 'alt', 'sort_order'];

    protected $attributes = ['alt' => ''];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'media_id' => 'integer', 'sort_order' => 'integer'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(SiteMedia::class, 'media_id');
    }
}
