<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One released version of a template: the preset as it was released. Never changed afterwards.
 *
 * @property int $id
 * @property int $template_id
 * @property int $version
 * @property array $preset
 * @property string $note
 * @property ?int $released_by
 */
class SiteTemplateVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['template_id', 'version', 'preset', 'note', 'released_by'];

    protected $casts = [
        'preset' => 'array',
        'version' => 'integer',
    ];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SiteTemplate::class, 'template_id');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
