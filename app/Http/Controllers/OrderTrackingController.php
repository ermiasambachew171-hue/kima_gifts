<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\OrderAccess;
use App\Support\StorefrontData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderTrackingController extends Controller
{
    public function show(Request $request): Response
    {
        if (blank($request->input('order_number', $request->input('order')))) {
            return Inertia::render('TrackOrder');
        }

        $order = $this->authorizedOrder($request);
        OrderAccess::grant($request, $order);

        return Inertia::render('TrackOrder', [
            'trackingOrder' => StorefrontData::trackingOrder($order),
        ]);
    }

    public function json(Request $request): JsonResponse
    {
        $order = $this->authorizedOrder($request);

        return response()->json([
            'order' => StorefrontData::trackingOrder($order, false),
        ]);
    }

    public function proofMedia(Order $order, string $path): StreamedResponse
    {
        $paths = $order->proof_media_paths ?? [];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'webp' => 'image/webp', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
        ];
        abort_unless(is_array($paths) && in_array($path, $paths, true)
            && str_starts_with($path, 'proof/') && ! str_contains($path, "\0")
            && ! in_array('..', explode('/', $path), true) && isset($mimeTypes[$extension]), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Content-Type' => $mimeTypes[$extension],
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizedOrder(Request $request): Order
    {
        $data = $request->validate([
            'order_number' => ['required_without:order', 'nullable', 'string', 'max:40'],
            'order' => ['required_without:order_number', 'nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $orderNumber = $data['order_number'] ?? $data['order'] ?? null;
        $order = Order::query()->with(['occasion', 'package', 'servicePackage', 'artist', 'histories'])
            ->where('order_number', $orderNumber)->first();

        if (! $order || ! OrderAccess::allows($request, $order, $data['email'] ?? null, $data['phone'] ?? null)) {
            throw ValidationException::withMessages([
                'order_number' => 'We could not find an order matching those details.',
            ]);
        }

        return $order;
    }
}
