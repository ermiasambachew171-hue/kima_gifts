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
    ): string {
        $mime = $file->getMimeType();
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
            $stored = Storage::disk('public')->put($path, file_get_contents($temporaryPath), 'public');

            if (! $stored) {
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
