<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MediaUploader
{
    public function __construct(private readonly ImageOptimizer $images) {}

    public function store(UploadedFile $file, string $directory): string
    {
        $mime = $file->getMimeType();

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            if ($file->getSize() > config('kima.proof.image_max_bytes')) {
                throw new InvalidArgumentException('Images must not exceed 8 MB.');
            }

            return $this->images->optimize($file, $directory);
        }

        $extension = match ($mime) {
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            default => throw new InvalidArgumentException('Only JPEG, PNG, WebP, MP4, and MOV files are allowed.'),
        };

        if ($file->getSize() > config('kima.proof.video_max_bytes')) {
            throw new InvalidArgumentException('Videos must not exceed 80 MB.');
        }

        return $file->storeAs(trim($directory, '/'), Str::uuid().'.'.$extension, 'public');
    }
}
