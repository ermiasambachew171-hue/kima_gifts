<?php

namespace App\Http\Controllers;

use App\Models\ChapaWebhookCall;
use App\Services\ChapaWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ChapaWebhookCallController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ChapaWebhookCall::class);
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'event' => ['nullable', 'string', 'max:80'],
            'processing_status' => ['nullable', 'string', 'max:40'],
            'mode' => ['nullable', 'string', 'max:20'],
            'order_number' => ['nullable', 'string', 'max:40'],
            'signature_valid' => ['nullable', 'boolean'],
        ]);

        $calls = ChapaWebhookCall::query()->with('order')
            ->when(filled($data['event'] ?? null), fn ($query) => $query->where('event', $data['event']))
            ->when(filled($data['processing_status'] ?? null), fn ($query) => $query->where('processing_status', $data['processing_status']))
            ->when(filled($data['mode'] ?? null), fn ($query) => $query->where('mode', $data['mode']))
            ->when(filled($data['order_number'] ?? null), fn ($query) => $query->whereHas(
                'order',
                fn ($orderQuery) => $orderQuery->where('order_number', $data['order_number']),
            ))
            ->when(array_key_exists('signature_valid', $data) && $data['signature_valid'] !== null,
                fn ($query) => $query->where('signature_valid', $request->boolean('signature_valid')))
            ->orderByDesc('first_received_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50));

        return response()->json([
            'data' => collect($calls->items())
                ->map(fn (ChapaWebhookCall $call): array => $call->toAuditArray())
                ->values(),
            'meta' => [
                'current_page' => $calls->currentPage(),
                'per_page' => $calls->perPage(),
                'total' => $calls->total(),
                'last_page' => $calls->lastPage(),
            ],
        ]);
    }

    public function show(ChapaWebhookCall $chapaWebhookCall): JsonResponse
    {
        Gate::authorize('view', $chapaWebhookCall);
        $chapaWebhookCall->load(['order', 'paymentTransaction']);

        return response()->json(['data' => $chapaWebhookCall->toAuditArray(true)]);
    }

    public function reverify(
        ChapaWebhookCall $chapaWebhookCall,
        ChapaWebhookService $webhooks,
    ): JsonResponse {
        Gate::authorize('reverify', $chapaWebhookCall);

        return $webhooks->reverify($chapaWebhookCall);
    }
}
