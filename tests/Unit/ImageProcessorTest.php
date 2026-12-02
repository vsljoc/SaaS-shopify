<?php

namespace Tests\Unit;

use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    public function test_oversized_photo_is_downscaled_reencoded_and_stored_on_public_disk(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image processing.');
        }
        Storage::fake('public');

        // A 3000x2000 JPEG with embedded "metadata" bytes that re-encoding must drop.
        $image = imagecreatetruecolor(3000, 2000);
        imagefilledrectangle($image, 0, 0, 3000, 2000, imagecolorallocate($image, 10, 120, 80));
        ob_start();
        imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        $bytes .= 'SECRET-PAYLOAD-NOT-PIXELS';
        $file = UploadedFile::fake()->createWithContent('photo.jpg', $bytes);

        $path = (new ImageProcessor)->store($file, 'sites/x/products', 1600, 1600);

        $this->assertNotNull($path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);

        $stored = Storage::disk('public')->get($path);
        $this->assertStringNotContainsString('SECRET-PAYLOAD-NOT-PIXELS', $stored);
        [$w, $h] = getimagesizefromstring($stored);
        $this->assertSame(1600, $w);
        $this->assertSame(1067, $h); // 2000 * (1600/3000) rounded
    }

    public function test_logo_keeps_alpha_as_png_and_is_not_upscaled(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image processing.');
        }
        Storage::fake('public');

        $image = imagecreatetruecolor(120, 60);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        $file = UploadedFile::fake()->createWithContent('logo.png', $bytes);

        $path = (new ImageProcessor)->store($file, 'sites/x/design', 600, 240, preserveAlpha: true);

        $this->assertNotNull($path);
        $this->assertStringEndsWith('.png', $path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame(120, $w); // never upscaled beyond source
        $this->assertSame(60, $h);
    }

    public function test_non_image_bytes_return_null(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image processing.');
        }
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('not-real.jpg', 'this is not an image');

        $this->assertNull((new ImageProcessor)->store($file, 'sites/x/products', 1600, 1600));
    }
}
