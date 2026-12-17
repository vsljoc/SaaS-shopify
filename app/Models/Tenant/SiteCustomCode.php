<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class SiteCustomCode extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_custom_code';
    protected $fillable = ['scope_key', 'page_id', 'draft_html', 'draft_css', 'draft_js'];
}
