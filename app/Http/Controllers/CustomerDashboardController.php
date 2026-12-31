<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\SavedRecipient;
use App\Rules\ValidPhoneNumber;
use App\Support\StorefrontData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $user->load(['orders.occasion', 'orders.package', 'orders.servicePackage', 'orders.artist', 'orders.items.product', 'savedRecipients']);

        return Inertia::render('Dashboard', [
            'customer' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'country' => $user->country,
            ],
            'dashboardOrders' => $user->orders->sortByDesc('created_at')->map(function ($order): array {
                $stages = OrderStatus::trackingStages();
                $stage = array_search($order->status, $stages, true);
                $image = $order->items->first()?->product?->imageUrl();

                return [
                    'number' => $order->order_number,
                    'date' => $order->created_at?->format('F j, Y'),
                    'recipient' => $order->recipient_name,
                    'occasion' => $order->occasion?->name ?? '',
                    'giftBundle' => $order->package?->name ?? '',
                    'serviceTier' => $order->servicePackage?->name ?? '',
                    'artistName' => $order->artist?->name,
                    'status' => $order->status->label(),
                    'statusKey' => $order->status->value,
                    'translations' => ['am' => array_filter([
                        'occasion' => $order->occasion?->name_am,
                        'giftBundle' => $order->package?->name_am,
                        'serviceTier' => $order->servicePackage?->name_am,
                        'artistName' => $order->artist?->name_am,
                    ], fn ($value): bool => filled($value))],
                    'stage' => $order->status === OrderStatus::Cancelled ? 0 : ($stage === false ? 0 : $stage),
                    'total' => (float) $order->total_amount,
                    'currency' => $order->currency,
                    'image' => $image ?: asset('images/hero-surprise.jpg'),
                ];
            })->values(),
            'recipients' => $user->savedRecipients->map(StorefrontData::recipient(...))->values(),
        ]);
    }

    public function storeRecipient(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', new ValidPhoneNumber],
            'city' => ['required', 'string', 'max:100'],
            'subCity' => ['nullable', 'string', 'max:100'],
            'relation' => ['nullable', 'string', 'max:60'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        $request->user()->savedRecipients()->updateOrCreate(
            ['phone' => $data['phone']],
            [
                'name' => $data['name'],
                'relationship' => $data['relation'] ?? null,
                'delivery_city' => $data['city'],
                'sub_city' => $data['subCity'] ?? '',
                'nearby_landmark' => $data['landmark'] ?? null,
                'delivery_address' => $data['address'] ?? null,
            ],
        );

        return back()->with('success', 'Recipient saved.');
    }

    public function destroyRecipient(Request $request, SavedRecipient $recipient): RedirectResponse
    {
        abort_unless($recipient->user_id === $request->user()->id, 403);
        $recipient->delete();

        return back()->with('success', 'Recipient removed.');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32', new ValidPhoneNumber],
            'country' => ['nullable', 'string', 'max:80'],
        ]);
        $user->update($data);

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // AuthenticateSession compares the password hash on subsequent requests,
        // so other web sessions are invalidated while this one stays active.
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();

        return back()->with('success', 'Password updated. Other devices have been signed out.');
    }
}
