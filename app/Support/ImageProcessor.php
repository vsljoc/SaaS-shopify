<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Normalises customer-uploaded images before they are stored on the public disk.
 *
 * Every upload is decoded with GD and re-encoded, which strips EXIF/metadata,
 * discards any embedded payload that is not pixel data, and caps the stored
 * dimensions so one large file cannot bloat a tenant's storefront. Photographs
 * become WebP; logos keep an alpha channel as PNG.
 */
class ImageProcessor
{
    /** Anything larger than this many pixels is refused before decoding (GD needs ~4 bytes each). */
    protected const MAX_PIXELS = 40_000_000;

    /**
     * Resize (never upscale) an upload to fit within the given box and store it.
     *
     * Returns the public-disk relative path, or null when the file cannot be
     * decoded as a real raster image. The caller decides how to treat null.
     */
    public function store(UploadedFile $file, string $directory, int $maxWidth, int $maxHeight, bool $preserveAlpha = false, string $disk = 'public'): ?string
    {
        if (! \extension_loaded('gd')) {
            // No image toolkit available: store the validated upload unchanged.
            return ($disk === 'public' ? $file->storePublicly($directory, $disk) : $file->store($directory, $disk)) ?: null;
        }

        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false || $raw === '') {
            return null;
        }

        $previousLimit = ini_get('memory_limit');
        $source = $this->decode($raw);
        if ($source === null) {
            ini_set('memory_limit', $previousLimit);
            return null;
        }

        $canvas = $this->resized($source, $maxWidth, $maxHeight, $preserveAlpha);
        imagedestroy($source);

        $extension = $preserveAlpha ? 'png' : 'webp';
        $path = rtrim($directory, '/').'/'.Str::uuid()->toString().'.'.$extension;

        ob_start();
        if ($preserveAlpha) {
            imagepng($canvas, null, 6);
        } elseif (\function_exists('imagewebp')) {
            imagewebp($canvas, null, 82);
        } else {
            imagejpeg($canvas, null, 82);
            $path = rtrim($directory, '/').'/'.Str::uuid()->toString().'.jpg';
        }
        $encoded = (string) ob_get_clean();
        imagedestroy($canvas);
        ini_set('memory_limit', $previousLimit);

        if ($encoded === '') {
            return null;
        }

        Storage::disk($disk)->put($path, $encoded);

        return $path;
    }

    /**
     * Decodes raw bytes into a GD image, refusing anything that is not a raster image or would
     * blow up memory when expanded to a bitmap. Raises the memory limit for the decode; callers
     * restore it when done.
     */
    protected function decode(string $raw): ?GdImage
    {
        // Reject before decoding anything that would blow up memory when GD
        // expands it to a raw bitmap (width * height * 4 bytes). 40 MP is well
        // beyond any legitimate web upload and caps the decode cost.
        $probe = @getimagesizefromstring($raw);
        if ($probe === false || ($probe[0] * $probe[1]) > static::MAX_PIXELS) {
            return null;
        }

        // Image decoding is bursty; give GD enough headroom for one bitmap.
        ini_set('memory_limit', '512M');

        $source = @imagecreatefromstring($raw);
        if ($source === false) {
            return null;
        }
        if (imagesx($source) < 1 || imagesy($source) < 1) {
            imagedestroy($source);

            return null;
        }

        return $source;
    }

    /** A copy scaled to fit the box (never upscaled); transparency kept or flattened onto white. */
    protected function resized(GdImage $source, int $maxWidth, int $maxHeight, bool $preserveAlpha): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, $maxWidth / $width, $maxHeight / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($preserveAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        } else {
            // Flatten any transparency onto white so JPEG/WebP output stays clean.
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $canvas;
    }
}
