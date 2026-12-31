<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A template one person made for themselves (design/notes/MCP.md). It is not in site_templates on purpose: the
 * gallery, the template switcher and the platform console read that table, and none of them may ever show this.
 * Read and change it only through App\Services\UserTemplateService, which looks at the owner every time.
 *
 * @property string $id
 * @property int $owner_id
 * @property string $kind
 * @property string $name
 * @property string $description
 * @property string $look
 * @property array $preset
 */
class UserTemplate extends Model
{
    use HasUuids;

    protected $fillable = ['owner_id', 'kind', 'name', 'description', 'look', 'preset'];

    protected $attributes = ['description' => ''];

    protected $casts = ['owner_id' => 'integer', 'preset' => 'array'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    /** Folder name of its pictures (templates/<folder>/v1). The underscore keeps it apart from every gallery key. */
    public function folder(): string
    {
        return 'u_'.$this->id;
    }
}
