<?php

namespace Tests\Unit;

use App\Services\MediaUploader;
use App\Support\Media;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MediaUploaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_proof_images_are_optimized_to_private_storage(): void
    {
        $path = $this->pngFixture(20, 20);

        try {
            $stored = app(MediaUploader::class)->store(
                new UploadedFile($path, 'proof.png', 'image/png', null, true),
                'proof',
                'local',
            );

            $this->assertStringStartsWith('proof/', $stored);
            $this->assertStringEndsWith('.webp', $stored);
            Storage::disk('local')->assertExists($stored);
            Storage::disk('public')->assertMissing($stored);
        } finally {
            @unlink($path);
        }
    }

    public function test_catalog_images_remain_on_public_storage_by_default(): void
    {
        $path = $this->pngFixture(20, 20);

        try {
            $stored = app(MediaUploader::class)->store(
                new UploadedFile($path, 'category.png', 'image/png', null, true),
                'categories',
            );

            Storage::disk('public')->assertExists($stored);
            Storage::disk('local')->assertMissing($stored);
        } finally {
            @unlink($path);
        }
    }

    public function test_image_dimensions_are_rejected_before_gd_decoding(): void
    {
        // A tiny PNG header with large IHDR dimensions exercises the pre-decode
        // guard without allocating a 25-megapixel image in the test runner.
        $path = $this->pngFixture(5000, 5000, false);

        try {
            $dimensions = getimagesize($path);
            $this->assertSame(5000, $dimensions[0]);
            $this->assertSame(5000, $dimensions[1]);

            app(MediaUploader::class)->store(
                new UploadedFile($path, 'large.png', 'image/png', null, true),
                'proof',
                'local',
            );
            $this->fail('Oversized image dimensions reached GD decoding.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('dimensions are too large', $exception->getMessage());
            Storage::disk('local')->assertDirectoryEmpty('proof');
        } finally {
            @unlink($path);
        }
    }

    public function test_occasion_video_upload_uses_public_storage_and_the_storefront_url(): void
    {
        $fixture = public_path('media/kima-hero.mp4');
        $this->assertFileExists($fixture);

        $stored = app(MediaUploader::class)->store(
            new UploadedFile($fixture, 'occasion-hero.mp4', 'video/mp4', null, true),
            'occasions',
        );

        $this->assertStringStartsWith('occasions/', $stored);
        $this->assertStringEndsWith('.mp4', $stored);
        Storage::disk('public')->assertExists($stored);
        $this->assertSame(Storage::disk('public')->url($stored), Media::url($stored));
        $this->assertSame(asset('media/kima-hero.mp4'), Media::url('/media/kima-hero.mp4'));
    }

    public function test_showcase_copy_leaves_the_original_proof_private(): void
    {
        Storage::disk('local')->put('proof/reaction.webp', 'private-proof-bytes');

        $publicPath = app(MediaUploader::class)->copyProofToShowcase('proof/reaction.webp');

        $this->assertStringStartsWith('showcase/', $publicPath);
        $this->assertStringEndsWith('.webp', $publicPath);
        $this->assertSame('private-proof-bytes', Storage::disk('local')->get('proof/reaction.webp'));
        $this->assertSame('private-proof-bytes', Storage::disk('public')->get($publicPath));
        Storage::disk('public')->assertMissing('proof/reaction.webp');
    }

    public function test_image_write_is_verified_on_the_filesystem(): void
    {
        $path = $this->pngFixture(20, 20);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnTrue();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        Storage::set('local', $disk);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('The optimized image could not be stored.');
            app(MediaUploader::class)->store(
                new UploadedFile($path, 'proof.png', 'image/png', null, true),
                'proof',
                'local',
            );
        } finally {
            @unlink($path);
        }
    }

    public function test_video_write_is_verified_on_the_filesystem(): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnTrue();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        Storage::set('local', $disk);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The video could not be stored.');
        app(MediaUploader::class)->store(
            new UploadedFile(public_path('media/kima-hero.mp4'), 'proof.mp4', 'video/mp4', null, true),
            'proof',
            'local',
        );
    }

    public function test_showcase_copy_is_verified_on_the_filesystem(): void
    {
        Storage::disk('local')->put('proof/reaction.webp', 'private-proof-bytes');
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnTrue();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        Storage::set('public', $disk);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The showcase media could not be stored.');
        app(MediaUploader::class)->copyProofToShowcase('proof/reaction.webp');
    }

    private function pngFixture(int $width, int $height, bool $complete = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kima-media-test-');
        $this->assertNotFalse($path);

        if ($complete) {
            $image = imagecreatetruecolor($width, $height);
            imagepng($image, $path);
            imagedestroy($image);

            return $path;
        }

        $data = pack('N2', $width, $height)."\x08\x02\x00\x00\x00";
        $ihdr = pack('N', strlen($data)).'IHDR'.$data.hash('crc32b', 'IHDR'.$data, true);
        file_put_contents($path, "\x89PNG\r\n\x1a\n".$ihdr);

        return $path;
    }
}
