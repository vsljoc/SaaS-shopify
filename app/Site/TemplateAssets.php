<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Services\SiteMediaService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * A template's pictures ("asset:<name>" values, design/notes/TEMPLATES.md §2). Files live on the
 * central public disk: a release copies the workspace's pictures to templates/<key>/v<n>/, a new
 * site copies them into its own media folder (sites/<id>/media/) and gets ordinary media rows,
 * so owners can replace or delete them like any upload. Every method that writes files must run
 * outside the tenant context (the filesystem bootstrapper re-roots the public disk inside one).
 */
final class TemplateAssets
{
    /** Folder of a release's pictures. */
    public static function directory(string $templateKey, int $version): string
    {
        return 'templates/'.$templateKey.'/v'.$version;
    }

    /**
     * Pictures for rendering a template demo: name => {url, srcset, alt, width, height}.
     *
     * @param  array<string, array>  $assets  SitePresets::assets()
     * @return array<string, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}>
     */
    public function resolve(array $assets): array
    {
        $out = [];
        foreach ($assets as $name => $asset) {
            $widths = $asset['widths'] ?? [];
            ksort($widths);
            $srcset = [];
            foreach ($widths as $width => $path) {
                $srcset[] = SiteMedia::urlFor($path).' '.$width.'w';
            }
            $out[$name] = [
                'url' => SiteMedia::urlFor($asset['path']),
                'srcset' => implode(', ', $srcset),
                'alt' => (string) ($asset['alt'] ?? ''),
                'width' => (int) ($asset['width'] ?? 0) ?: null,
                'height' => (int) ($asset['height'] ?? 0) ?: null,
            ];
        }

        return $out;
    }

    /**
     * Copies a workspace's pictures into a release folder. $media: media id (or asset name) => site_media row
     * values (path, widths, width, height, bytes, mime, alt, name). Pictures whose files are gone
     * are left out.
     *
     * @param  array<int, array>  $media
     * @return array{assets: array<string, array>, files: list<string>}  asset name => data, and every file written
     */
    public function snapshot(array $media, string $templateKey, int $version): array
    {
        $this->assertCentral();
        $directory = self::directory($templateKey, $version);
        $assets = [];
        $files = [];
        foreach ($media as $id => $row) {
            // Media rows are named m<id>; old single pictures keep the name they were given (p<id>, w<id>).
            $name = is_int($id) ? 'm'.$id : (string) $id;
            $copied = $this->copyFiles($row, $directory, $name, $files);
            if ($copied === null) {
                continue;
            }
            $assets[$name] = $copied + [
                'width' => (int) ($row['width'] ?? 1),
                'height' => (int) ($row['height'] ?? 1),
                'alt' => mb_substr((string) ($row['alt'] ?? ''), 0, 200),
                'name' => mb_substr((string) ($row['name'] ?? $name), 0, 255),
                'mime' => (string) ($row['mime'] ?? 'image/webp'),
                'bytes' => (int) ($row['bytes'] ?? 0),
            ];
        }
        return ['assets' => $assets, 'files' => $files];
    }

    /**
     * Copies a preset's pictures into a site's media folder. Returns, for each picture copied,
     * the site_media row to insert (PresetInstaller inserts them in the site's schema), and every
     * file written so a failed install can remove them.
     *
     * @param  array<string, array>  $assets  SitePresets::assets()
     * @return array{rows: array<string, array>, files: list<string>}
     */
    public function copyToSite(Tenant $site, array $assets): array
    {
        $this->assertCentral();
        $rows = [];
        $files = [];
        foreach ($assets as $name => $asset) {
            $copied = $this->copyFiles($asset, SiteMediaService::directory($site), 'tpl-'.Str::lower(Str::random(12)), $files);
            if ($copied === null) {
                continue;
            }
            $rows[$name] = $copied + [
                'name' => mb_substr((string) ($asset['name'] ?? $name), 0, 255),
                'width' => (int) ($asset['width'] ?? 1),
                'height' => (int) ($asset['height'] ?? 1),
                'bytes' => (int) ($asset['bytes'] ?? 0),
                'mime' => (string) ($asset['mime'] ?? 'image/webp'),
                'alt' => mb_substr((string) ($asset['alt'] ?? ''), 0, 200),
            ];
        }

        return ['rows' => $rows, 'files' => $files];
    }

    /** @param list<string> $files */
    public function deleteFiles(array $files): void
    {
        if ($files !== []) {
            $this->assertCentral();
            Storage::disk('public')->delete($files);
        }
    }

    /**
     * Copies one picture's files (main path + every width) into $directory as <name>-<width>.<ext>.
     *
     * @param  list<string>  $written  appended with every file written
     * @return array{path: string, widths: array<string, string>}|null  null when the main file is missing
     */
    private function copyFiles(array $source, string $directory, string $name, array &$written): ?array
    {
        $disk = Storage::disk('public');
        $main = (string) ($source['path'] ?? '');
        if ($main === '' || str_contains($main, '..') || ! $disk->exists($main)) {
            return null;
        }
        $target = static function (string $path, string|int $width) use ($directory, $name): string {
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'webp';

            return $directory.'/'.$name.'-'.$width.'.'.(in_array($extension, ['webp', 'jpg', 'jpeg', 'png'], true) ? $extension : 'webp');
        };
        $widths = [];
        $mainTarget = null;
        foreach (is_array($source['widths'] ?? null) ? $source['widths'] : [] as $width => $path) {
            if (! is_string($path) || str_contains($path, '..') || ! $disk->exists($path)) {
                continue;
            }
            $to = $target($path, (int) $width);
            if (! in_array($to, $written, true)) {
                $disk->copy($path, $to);
                $written[] = $to;
            }
            $widths[(string) (int) $width] = $to;
            if ($path === $main) {
                $mainTarget = $to;
            }
        }
        if ($mainTarget === null) {
            $mainTarget = $target($main, (int) ($source['width'] ?? 0) ?: 'full');
            if (! in_array($mainTarget, $written, true)) {
                $disk->copy($main, $mainTarget);
                $written[] = $mainTarget;
            }
        }

        return ['path' => $mainTarget, 'widths' => $widths];
    }

    private function assertCentral(): void
    {
        if (tenancy()->initialized) {
            throw new LogicException('Template pictures must be copied outside the tenant context.');
        }
    }
}
