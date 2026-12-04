<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A node of the store's category tree (depth 0–3). Its address is /shop/{path of slugs}. */
class SiteCategory extends Model
{
    public const MAX_DEPTH = 3;

    protected $connection = 'tenant';
    protected $table = 'site_categories';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['parent_id', 'name', 'slug', 'tagline', 'description', 'image_media_id', 'banner_media_id',
        'show_in_menu', 'featured', 'visible', 'depth', 'sort_order', 'seo_title', 'seo_description'];

    protected $attributes = ['tagline' => '', 'description' => '', 'seo_title' => '', 'seo_description' => ''];

    protected function casts(): array
    {
        return ['parent_id' => 'integer', 'image_media_id' => 'integer', 'banner_media_id' => 'integer', 'show_in_menu' => 'boolean',
            'featured' => 'boolean', 'visible' => 'boolean', 'depth' => 'integer', 'sort_order' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(SiteProduct::class, 'site_category_product', 'category_id', 'product_id')
            ->withPivot(['is_primary', 'sort_order']);
    }
}
