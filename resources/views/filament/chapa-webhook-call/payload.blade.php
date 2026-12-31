@php
    $state = isset($getState) ? $getState() : null;
    $json = $state === null ? null : json_encode(
        $state,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
    );
@endphp

<div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-950 dark:border-gray-700">
    <pre class="max-h-96 overflow-auto whitespace-pre-wrap break-words p-4 text-xs leading-5 text-gray-100">{{ $state === null ? 'No data recorded.' : ($json ?: 'Unable to display this payload.') }}</pre>
</div>
