<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateCategory extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    public function templates(): HasMany
    {
        return $this->hasMany(SiteTemplate::class, 'template_category_id');
    }
}
