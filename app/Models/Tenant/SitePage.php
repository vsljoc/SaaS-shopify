<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/**
 * A page of the page builder, in the tenant schema. `draft` and `published` are section lists
 * (see App\Site\Sections\SectionValidator); published is null until the first publish.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $kind
 * @property bool $visible
 * @property array $draft
 * @property ?array $published
 */
class SitePage extends Model
{
    public const KIND_HOME = 'home';
    public const KIND_PAGE = 'page';

    protected $connection = 'tenant';
    protected $table = 'site_pages';

    /** Same as the PostgreSQL grammar's format; pinned so dates still cast after tenancy ends. */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = [
        'title', 'slug', 'kind', 'visible', 'draft', 'published', 'seo_title', 'seo_description',
        'sort_order', 'draft_saved_at', 'published_at',
    ];

    protected $attributes = [
        'kind' => self::KIND_PAGE,
        'visible' => true,
        'draft' => '[]',
        'seo_title' => '',
        'seo_description' => '',
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'visible' => 'boolean',
            'draft' => 'array',
            'published' => 'array',
            'sort_order' => 'integer',
            'draft_saved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function isHome(): bool
    {
        return $this->kind === self::KIND_HOME;
    }

    /** "draft" (never published), "live" (published = draft) or "changed" (draft differs). */
    public function status(): string
    {
        if ($this->published === null) {
            return 'draft';
        }

        return \App\Support\CanonicalJson::same($this->draft, $this->published) ? 'live' : 'changed';
    }
}
