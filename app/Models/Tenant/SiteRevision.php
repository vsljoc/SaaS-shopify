<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/**
 * A published version of a page's sections (page_id set) or of the theme (page_id null).
 *
 * @property int $id
 * @property ?int $page_id
 * @property array $document
 */
class SiteRevision extends Model
{
    public const KEEP = 30;

    public const UPDATED_AT = null;

    protected $connection = 'tenant';
    protected $table = 'site_revisions';

    /** Same as the PostgreSQL grammar's format; pinned so dates still cast after tenancy ends. */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['page_id', 'document', 'published_by'];

    protected function casts(): array
    {
        return [
            'page_id' => 'integer',
            'document' => 'array',
            'published_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
