<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class MediaUploader
{
    public function __construct(private readonly ImageOptimizer $images) {}

    public function store(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        if (! in_array($disk, ['public', 'local'], true)) {
            throw new InvalidArgumentException('Unsupported media disk.');
        }

        $mime = $file->getMimeType();

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            if ($file->getSize() > config('kima.proof.image_max_bytes')) {
                throw new InvalidArgumentException('Images must not exceed 8 MB.');
            }

            return $this->images->optimize($file, $directory, disk: $disk);
        }

        $extension = match ($mime) {
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            default => throw new InvalidArgumentException('Only JPEG, PNG, WebP, MP4, and MOV files are allowed.'),
        };

        if ($file->getSize() > config('kima.proof.video_max_bytes')) {
            throw new InvalidArgumentException('Videos must not exceed 80 MB.');
        }

        $path = $file->storeAs(trim($directory, '/'), Str::uuid().'.'.$extension, $disk);
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The video could not be stored.');
        }

        return $path;
    }

    public function copyProofToShowcase(string $proofPath): string
    {
        $extension = strtolower(pathinfo($proofPath, PATHINFO_EXTENSION));
        $validPath = str_starts_with($proofPath, 'proof/')
            && ! str_contains($proofPath, "\0")
            && ! in_array('..', explode('/', $proofPath), true);
        if (! $validPath || ! in_array($extension, ['webp', 'jpg', 'jpeg', 'png', 'mp4', 'mov'], true)) {
            throw new InvalidArgumentException('The selected proof media cannot be published.');
        }

        $private = Storage::disk('local');
        if (! $private->exists($proofPath)) {
            throw new InvalidArgumentException('The selected proof media is no longer available.');
        }

        $target = 'showcase/'.Str::uuid().'.'.$extension;
        $stream = $private->readStream($proofPath);
        if (! is_resource($stream)) {
            throw new RuntimeException('The proof media could not be read.');
        }

        try {
            $stored = Storage::disk('public')->put($target, $stream);
        } finally {
            fclose($stream);
        }
        if (! $stored) {
            throw new RuntimeException('The showcase media could not be stored.');
        }

        return $target;
    }
}
