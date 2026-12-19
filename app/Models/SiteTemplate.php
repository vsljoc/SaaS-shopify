<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A site template (design/notes/TEMPLATES.md): a style, optional palette overrides and the
 * current released preset. Central table; read through App\Site\TemplateRegistry.
 *
 * @property int $id
 * @property string $key
 * @property string $kind
 * @property string $name
 * @property string $description
 * @property string $style
 * @property ?array $palette
 * @property string $status
 * @property int $version
 * @property ?array $preset
 * @property ?string $thumbnail_path
 * @property ?string $workspace_tenant_id
 * @property ?string $based_on
 * @property int $sort_order
 * @property bool $builtin
 */
class SiteTemplate extends Model
{
    public const STATUSES = ['draft', 'published', 'hidden'];

    public const KINDS = ['ecommerce', 'dynamic_website'];

    /** Columns for manifests and lists; the preset can be large and is loaded only when needed. */
    public const LIST_COLUMNS = [
        'id', 'key', 'kind', 'template_category_id', 'color_tags', 'name', 'description', 'style', 'palette', 'status', 'version', 'thumbnail_path',
        'workspace_tenant_id', 'based_on', 'sort_order', 'builtin', 'created_by', 'released_by', 'released_at',
        'created_at', 'updated_at',
    ];

    protected $fillable = [
        'key', 'kind', 'template_category_id', 'color_tags', 'name', 'description', 'style', 'palette', 'status', 'version', 'preset', 'thumbnail_path',
        'workspace_tenant_id', 'based_on', 'sort_order', 'builtin', 'created_by', 'released_by', 'released_at',
    ];

    protected $casts = [
        'palette' => 'array',
        'preset' => 'array',
        'version' => 'integer',
        'sort_order' => 'integer',
        'builtin' => 'boolean',
        'released_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SiteTemplateVersion::class, 'template_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'workspace_tenant_id');
    }

    public function templateCategory(): BelongsTo
    {
        return $this->belongsTo(TemplateCategory::class, 'template_category_id');
    }

    /** Released at least once (a built-in counts as version 1). */
    public function isReleased(): bool
    {
        return $this->version >= 1;
    }
}
