<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** One article of a site's blog. */
class SitePost extends Model
{
    protected $connection = 'tenant';

    // Said here, so dates can be read after the site's connection is closed.
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['slug', 'title', 'summary', 'body', 'author', 'image_path', 'status', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    /** What visitors can read now. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'published')->where('published_at', '<=', now());
    }

    /** draft, waiting (for its day) or live */
    public function state(): string
    {
        return $this->status !== 'published' ? 'draft' : ($this->published_at?->isFuture() ? 'waiting' : 'live');
    }

    /** The text as HTML. Written by the owner as Markdown; HTML they type shows as text and never runs. */
    public function html(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
    }

    public function lead(): string
    {
        return $this->summary !== '' ? (string) $this->summary : Str::limit(trim((string) preg_replace('/\s+/', ' ', strip_tags($this->html()))), 200);
    }
}
