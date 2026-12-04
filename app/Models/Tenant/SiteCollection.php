<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A hand-picked, ordered set of products, shown at /collections/{slug}. */
class SiteCollection extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_collections';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['name', 'slug', 'description', 'image_media_id', 'status', 'sort_order', 'seo_title', 'seo_description'];

    protected $attributes = ['description' => '', 'status' => 'draft', 'seo_title' => '', 'seo_description' => ''];

    protected function casts(): array
    {
        return ['image_media_id' => 'integer', 'sort_order' => 'integer'];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(SiteProduct::class, 'site_collection_product', 'collection_id', 'product_id')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }
}
