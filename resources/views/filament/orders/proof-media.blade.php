@php($paths = $getState() ?? [])
@php($order = $getRecord())

<div class="space-y-4">
    @forelse ($paths as $path)
        @php($url = \App\Support\Media::proofUrl($order, $path))
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50">
            @if (preg_match('/\.(mp4|mov)$/i', $path))
                <video src="{{ $url }}" controls preload="metadata" class="max-h-[480px] w-full bg-black"></video>
            @else
                <img src="{{ $url }}" alt="Delivery and reaction proof" class="max-h-[480px] w-full object-contain" loading="lazy">
            @endif
            <div class="flex items-center justify-between gap-4 px-4 py-3 text-xs">
                <span class="truncate text-gray-500">{{ basename($path) }}</span>
                <a href="{{ $url }}" target="_blank" rel="noopener" class="shrink-0 font-semibold text-primary-600">Open original</a>
            </div>
        </div>
    @empty
        <div class="rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center text-sm text-gray-500">
            No delivery or reaction proof has been uploaded yet.
        </div>
    @endforelse
</div>
