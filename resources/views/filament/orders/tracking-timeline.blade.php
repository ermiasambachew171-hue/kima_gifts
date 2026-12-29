@php
    $order = isset($getRecord) ? $getRecord() : ($record ?? null);
    $stages = \App\Enums\OrderStatus::trackingStages();
    $currentIndex = collect($stages)->search(fn ($stage) => $stage === $order?->status);
    $histories = $order?->histories ?? collect();
@endphp

<div class="space-y-4" data-tracking-timeline>
    <div>
        <h3 class="text-sm font-semibold text-gray-950">Tracking progress</h3>
        <p class="mt-1 text-xs leading-5 text-gray-500">All seven stages are shown in their required order. Only the next stage can be submitted; cancellation is a separate audited action.</p>
    </div>

    @if ($order?->status === \App\Enums\OrderStatus::Cancelled)
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            This order was cancelled. Its tracking sequence is closed and cannot be resumed.
        </div>
    @endif

    <ol class="space-y-2">
        @foreach ($stages as $index => $stage)
            @php
                $history = $histories->first(fn ($item) => $item->status === $stage);
                $isCurrent = $currentIndex === $index;
                $isComplete = $history !== null || ($currentIndex !== false && $index < $currentIndex) || ($isCurrent && $stage === \App\Enums\OrderStatus::Completed);
                $stateLabel = $isCurrent && ! $isComplete ? 'Current stage' : ($isComplete ? 'Reached' : 'Upcoming');
            @endphp
            <li class="rounded-xl border px-4 py-3 {{ $isCurrent ? 'border-primary-300 bg-primary-50' : ($isComplete ? 'border-green-200 bg-green-50/50' : 'border-gray-200 bg-gray-50') }}">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $isComplete ? 'bg-green-600 text-white' : ($isCurrent ? 'bg-primary-600 text-white' : 'bg-gray-200 text-gray-600') }}">
                        @if ($isComplete) ✓ @else {{ $index + 1 }} @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold {{ $isCurrent || $isComplete ? 'text-gray-950' : 'text-gray-500' }}">{{ $stage->label() }}</p>
                            <span class="text-[11px] font-medium {{ $isCurrent ? 'text-primary-700' : 'text-gray-500' }}">{{ $isCurrent && ! $isComplete ? 'Current stage' : $stateLabel }}</span>
                        </div>
                        @if ($history?->created_at)
                            <p class="mt-1 text-xs text-gray-500">{{ $history->created_at->format('M d, Y · H:i') }}</p>
                        @endif
                        @if ($history?->public_note)
                            <p class="mt-2 text-xs leading-5 text-gray-600">{{ $history->public_note }}</p>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>

    @if ($order?->status?->next())
        <p class="rounded-xl bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-800"><strong>Next permitted stage:</strong> {{ $order->status->next()->label() }}. Stages cannot be skipped.</p>
    @elseif ($order?->status === \App\Enums\OrderStatus::Completed)
        <p class="rounded-xl bg-green-50 px-4 py-3 text-xs leading-5 text-green-800">This order is complete. No further tracking transitions are permitted.</p>
    @endif
</div>
