<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ImageOptimizer
{
    public function optimize(
        UploadedFile $file,
        string $directory,
        int $maxWidth = 1600,
        int $maxHeight = 1600,
        int $quality = 82,
        string $disk = 'public',
    ): string {
        $mime = $file->getMimeType();
        $dimensions = @getimagesize($file->getPathname());
        $maxDimension = (int) config('kima.proof.image_max_dimension', 8000);
        $maxPixels = (int) config('kima.proof.image_max_pixels', 16000000);
        if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new InvalidArgumentException('The upload must be a valid JPEG, PNG, or WebP image.');
        }
        if ($dimensions[0] > $maxDimension || $dimensions[1] > $maxDimension
            || $dimensions[0] > intdiv($maxPixels, $dimensions[1])) {
            throw new InvalidArgumentException("Image dimensions are too large. Maximum: {$maxDimension} × {$maxDimension} and {$maxPixels} pixels.");
        }

        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file->getPathname()),
            'image/png' => @imagecreatefrompng($file->getPathname()),
            'image/webp' => @imagecreatefromwebp($file->getPathname()),
            default => false,
        };

        if (! $source) {
            throw new InvalidArgumentException('The upload must be a valid JPEG, PNG, or WebP image.');
        }

        $temporaryPath = null;

        try {
            imagepalettetotruecolor($source);
            imagealphablending($source, true);
            imagesavealpha($source, true);

            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1, $maxWidth / $width, $maxHeight / $height);

            $image = $scale < 1
                ? imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BILINEAR_FIXED)
                : $source;

            if (! $image) {
                throw new RuntimeException('The image could not be resized.');
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);
            $temporaryPath = tempnam(sys_get_temp_dir(), 'kima-image-');

            if (! imagewebp($image, $temporaryPath, max(0, min(100, $quality)))) {
                throw new RuntimeException('The optimized image could not be encoded.');
            }

            $path = trim($directory, '/').'/'.Str::uuid().'.webp';
            $contents = file_get_contents($temporaryPath);
            if ($contents === false) {
                throw new RuntimeException('The optimized image could not be read.');
            }
            $stored = Storage::disk($disk)->put($path, $contents, $disk === 'public' ? 'public' : 'private');

            if (! $stored || ! Storage::disk($disk)->exists($path)) {
                throw new RuntimeException('The optimized image could not be stored.');
            }

            if ($image !== $source) {
                imagedestroy($image);
            }

            return $path;
        } finally {
            imagedestroy($source);
            if ($temporaryPath && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }
}
