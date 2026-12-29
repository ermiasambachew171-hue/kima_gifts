<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class ProofUploadRegistry
{
    private const SESSION_KEY = 'kima_proof_uploads';

    public function store(TemporaryUploadedFile $file, Order $order): string
    {
        abort_unless(auth()->user()?->can('upload_delivery_proof') ?? false, 403);

        $path = app(MediaUploader::class)->store($file, 'proof', 'local');
        $uploads = session()->get(self::SESSION_KEY, []);
        $uploads[] = [
            'path' => $path,
            'order_id' => $order->id,
            'user_id' => auth()->id(),
        ];
        session()->put(self::SESSION_KEY, $uploads);

        return $path;
    }

    public function allows(Order $order, string $path): bool
    {
        return in_array($path, $this->paths($order), true)
            && Storage::disk('local')->exists($path);
    }

    /** @param array<int, mixed> $paths */
    public function validate(Order $order, array $paths): void
    {
        foreach ($paths as $path) {
            if (! is_string($path) || ! $this->allows($order, $path)) {
                throw ValidationException::withMessages([
                    'proof_media_paths' => 'Each proof file must be uploaded in this action for this order. Please upload the files again.',
                ]);
            }
        }
    }

    /** @param array<int, string> $paths */
    public function forget(Order $order, array $paths): void
    {
        $uploads = array_values(array_filter(
            session()->get(self::SESSION_KEY, []),
            fn (mixed $upload): bool => ! is_array($upload)
                || (int) ($upload['order_id'] ?? 0) !== (int) $order->id
                || (int) ($upload['user_id'] ?? 0) !== (int) auth()->id()
                || ! in_array($upload['path'] ?? null, $paths, true),
        ));
        session()->put(self::SESSION_KEY, $uploads);
    }

    /** @return array<int, string> */
    private function paths(Order $order): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $upload): ?string => is_array($upload)
                && (int) ($upload['order_id'] ?? 0) === (int) $order->id
                && (int) ($upload['user_id'] ?? 0) === (int) auth()->id()
                && is_string($upload['path'] ?? null)
                    ? $upload['path']
                    : null,
            session()->get(self::SESSION_KEY, []),
        )));
    }
}
