<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteProject extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_projects';
    protected $fillable = ['slug', 'title', 'summary', 'body', 'status', 'image_path', 'sample'];

    protected $casts = ['sample' => 'boolean'];
}
