<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Media library copies: each picture is re-encoded (metadata and non-pixel payloads dropped) into
 * WebP files at 400, 800, 1200 and 1600 px wide, never upscaled: a picture narrower than a width
 * gets one more copy at its own width instead. Transparency is kept (logos). Files are written to
 * the central public disk as {directory}/{name}-{width}.webp, so this must run before tenancy
 * starts (the filesystem bootstrapper re-roots the public disk per tenant).
 */
class MediaImageProcessor extends ImageProcessor
{
    public const WIDTHS = [400, 800, 1200, 1600];

    /** The tallest copy we keep; very tall pictures are scaled to fit it as well. */
    private const MAX_HEIGHT = 3200;

    /**
     * @return array{path: string, widths: array<string, string>, width: int, height: int, bytes: int, mime: string}|null
     *         null when the bytes are not a decodable raster image
     */
    public function storeResponsive(string $raw, string $directory, ?string $name = null): ?array
    {
        if ($raw === '' || ! \extension_loaded('gd')) {
            return null;
        }
        $name ??= Str::uuid()->toString();
        $directory = rtrim($directory, '/');
        $previousLimit = ini_get('memory_limit');
        $source = $this->decode($raw);
        if ($source === null) {
            ini_set('memory_limit', $previousLimit);

            return null;
        }

        $sourceWidth = imagesx($source);
        $targets = array_values(array_filter(self::WIDTHS, static fn (int $w): bool => $w < $sourceWidth));
        if ($sourceWidth <= max(self::WIDTHS)) {
            $targets[] = $sourceWidth;
        } else {
            $targets = self::WIDTHS;
        }
        $targets = array_values(array_unique($targets));
        sort($targets);

        $webp = \function_exists('imagewebp');
        $written = [];
        $largest = null;
        try {
            foreach ($targets as $target) {
                $canvas = $this->resized($source, $target, self::MAX_HEIGHT, preserveAlpha: $webp);
                ob_start();
                if ($webp) {
                    imagewebp($canvas, null, 82);
                } else {
                    imagejpeg($canvas, null, 82);
                }
                $encoded = (string) ob_get_clean();
                $actualWidth = imagesx($canvas);
                $actualHeight = imagesy($canvas);
                imagedestroy($canvas);
                if ($encoded === '') {
                    throw new \RuntimeException('Encoding failed.');
                }
                $path = $directory.'/'.$name.'-'.$actualWidth.($webp ? '.webp' : '.jpg');
                Storage::disk('public')->put($path, $encoded);
                $written[(string) $actualWidth] = $path;
                $largest = ['path' => $path, 'width' => $actualWidth, 'height' => $actualHeight, 'bytes' => strlen($encoded)];
            }
        } catch (\Throwable) {
            Storage::disk('public')->delete(array_values($written));
            $written = [];
            $largest = null;
        } finally {
            imagedestroy($source);
            ini_set('memory_limit', $previousLimit);
        }

        if ($largest === null) {
            return null;
        }

        return [
            'path' => $largest['path'],
            'widths' => $written,
            'width' => $largest['width'],
            'height' => $largest['height'],
            'bytes' => $largest['bytes'],
            'mime' => $webp ? 'image/webp' : 'image/jpeg',
        ];
    }
}
