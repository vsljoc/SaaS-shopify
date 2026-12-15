<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteCollection;
use App\Models\Tenant\SiteProductImage;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A store product. Price is in integer paise; `stock_quantity` is the total of its active
 * variants (kept in step by the catalogue and checkout services); `image_path` is the legacy
 * single picture, used only when the gallery is empty.
 */
class SiteProduct extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_products';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['slug', 'name', 'description', 'short_description', 'price_minor', 'compare_at_minor', 'currency',
        'stock_quantity', 'status', 'image_path', 'tags', 'details', 'featured', 'seo_title', 'seo_description', 'sample'];

    protected $attributes = ['short_description' => '', 'tags' => '[]', 'details' => '[]', 'seo_title' => '', 'seo_description' => ''];

    protected $casts = ['price_minor' => 'integer', 'compare_at_minor' => 'integer', 'stock_quantity' => 'integer',
        'tags' => 'array', 'details' => 'array', 'featured' => 'boolean', 'sample' => 'boolean'];

    public function images(): HasMany
    {
        return $this->hasMany(SiteProductImage::class, 'product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(SiteProductOption::class, 'product_id')->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(SiteProductVariant::class, 'product_id')->orderBy('position')->orderBy('id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(SiteCategory::class, 'site_category_product', 'product_id', 'category_id')
            ->withPivot(['is_primary', 'sort_order']);
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(SiteCollection::class, 'site_collection_product', 'product_id', 'collection_id')
            ->withPivot('sort_order');
    }
}
