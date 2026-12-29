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
        $size = $file->getSize();
        if (! is_int($size) || $size < 1) {
            throw new InvalidArgumentException('The uploaded file is empty or could not be read.');
        }

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            if ($size > config('kima.proof.image_max_bytes')) {
                throw new InvalidArgumentException('Images must not exceed 8 MB.');
            }

            return $this->storeImage($file, $directory, $disk);
        }

        $extension = match ($mime) {
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            default => throw new InvalidArgumentException('Only JPEG, PNG, WebP, MP4, and MOV files are allowed.'),
        };

        if ($size > config('kima.proof.video_max_bytes')) {
            throw new InvalidArgumentException('Videos must not exceed 80 MB.');
        }

        $path = trim($directory, '/').'/'.Str::uuid().'.'.$extension;
        $stream = $this->readStream($file);

        try {
            $stored = Storage::disk($disk)->put(
                $path,
                $stream,
                $disk === 'public' ? 'public' : 'private',
            );
        } finally {
            fclose($stream);
        }

        // Livewire's TemporaryUploadedFile::storeAs() can return a path even
        // when the underlying write failed. Check both the write and the object.
        if (! $stored || ! Storage::disk($disk)->exists($path)) {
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
        if (! $stored || ! Storage::disk('public')->exists($target)) {
            throw new RuntimeException('The showcase media could not be stored.');
        }

        return $target;
    }

    private function storeImage(UploadedFile $file, string $directory, string $disk): string
    {
        // GD needs a local filename. Livewire temporary uploads may live on a
        // remote disk, so stream them to a local temporary file when necessary.
        if (! method_exists($file, 'readStream')) {
            return $this->images->optimize($file, $directory, disk: $disk);
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'kima-upload-');
        if ($temporaryPath === false) {
            throw new RuntimeException('The image could not be prepared for optimization.');
        }

        $input = $this->readStream($file);
        $output = fopen($temporaryPath, 'wb');
        if (! is_resource($output)) {
            fclose($input);
            @unlink($temporaryPath);
            throw new RuntimeException('The image could not be prepared for optimization.');
        }

        try {
            if (stream_copy_to_stream($input, $output) === false) {
                throw new RuntimeException('The image could not be prepared for optimization.');
            }
        } finally {
            fclose($input);
            fclose($output);
        }

        try {
            $localFile = new UploadedFile(
                $temporaryPath,
                $file->getClientOriginalName(),
                $file->getMimeType(),
                null,
                true,
            );

            return $this->images->optimize($localFile, $directory, disk: $disk);
        } finally {
            @unlink($temporaryPath);
        }
    }

    /** @return resource */
    private function readStream(UploadedFile $file)
    {
        $stream = method_exists($file, 'readStream')
            ? $file->readStream()
            : fopen($file->getPathname(), 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        return $stream;
    }
}
