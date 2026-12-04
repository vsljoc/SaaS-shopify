<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/**
 * One picture in the site's media library. Files are on the central public disk; `widths` maps
 * each stored width to its path and `path` is the largest copy.
 *
 * @property int $id
 * @property string $path
 * @property array<string, string> $widths
 */
class SiteMedia extends Model
{
    protected $connection = 'tenant';
    protected $table = 'site_media';

    /** Same as the PostgreSQL grammar's format; pinned so dates still cast after tenancy ends. */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['path', 'name', 'widths', 'width', 'height', 'bytes', 'mime', 'alt', 'uploaded_by'];

    protected $attributes = ['alt' => '', 'widths' => '{}'];

    protected function casts(): array
    {
        return [
            'widths' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    /** A safe display name from an uploaded file's client name (no folders, no control characters). */
    public static function cleanName(?string $name): ?string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(strtr((string) $name, ['\\' => '/']))));

        return $name === '' ? null : mb_substr($name, 0, 255);
    }

    /** What the editor needs to show the picture without paging the library. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url(),
            'thumb' => self::urlFor($this->thumbPath()),
            'alt' => (string) $this->alt,
            'width' => $this->width,
            'height' => $this->height,
            'bytes' => $this->bytes,
        ];
    }

    public static function urlFor(string $path): string
    {
        return global_asset('storage/'.ltrim($path, '/'));
    }

    public function url(): string
    {
        return self::urlFor($this->path);
    }

    /** Path of the smallest copy (for library thumbnails). */
    public function thumbPath(): string
    {
        $widths = $this->sortedWidths();

        return $widths === [] ? $this->path : reset($widths);
    }

    public function srcset(): string
    {
        $parts = [];
        foreach ($this->sortedWidths() as $width => $path) {
            $parts[] = self::urlFor($path).' '.$width.'w';
        }

        return implode(', ', $parts);
    }

    /** Every stored file (all widths plus the main path), for deletion. @return list<string> */
    public function files(): array
    {
        return array_values(array_unique(array_merge([$this->path], array_values($this->sortedWidths()))));
    }

    /** @return array<int, string> width => path, smallest first */
    private function sortedWidths(): array
    {
        $widths = [];
        foreach (is_array($this->widths) ? $this->widths : [] as $width => $path) {
            if (is_numeric($width) && is_string($path) && $path !== '') {
                $widths[(int) $width] = $path;
            }
        }
        ksort($widths);

        return $widths;
    }
}
