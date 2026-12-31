<?php

namespace App\Filament\Actions;

use App\Enums\ArtistBookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Artist;
use App\Models\Order;
use App\Services\CustomerMailer;
use App\Services\ManualPaymentConfirmation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderQuickActions
{
    public static function confirmManualPayment(): Action
    {
        return Action::make('confirmManualPayment')
            ->label('Confirm Manual Payment')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (Order $record): bool => self::canConfirmPayment()
                && $record->status === OrderStatus::OrderReceived
                && in_array($record->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)
                && $record->payment_gateway !== 'demo')
            ->modalDescription('Use only after verifying an offline or externally processed payment. This does not call Chapa and cannot confirm a local demo order.')
            ->schema([
                TextInput::make('payment_reference')->label('Verified payment reference')->required()->maxLength(190)
                    ->helperText('Use the bank, mobile-money, or other offline reference you independently verified.'),
                Textarea::make('internal_note')->label('How was this payment verified?')->required()->rows(3),
                Toggle::make('confirmed')->label('I independently verified this payment and authorize confirmation')->accepted(),
                Toggle::make('notify_customer')->label('Email the customer')->default(false),
            ])
            ->action(function (Order $record, array $data): void {
                $result = app(ManualPaymentConfirmation::class)->confirm(
                    $record,
                    auth()->user(),
                    (string) ($data['payment_reference'] ?? ''),
                    (string) ($data['internal_note'] ?? ''),
                    (bool) ($data['confirmed'] ?? false),
                );

                if (($data['notify_customer'] ?? false) && $result['history']) {
                    $mailer = app(CustomerMailer::class);
                    if ($result['order']->payment_status === PaymentStatus::Paid
                        && $result['history']->status !== OrderStatus::PaymentConfirmed) {
                        $mailer->paymentConfirmed($result['order']);
                    }
                    $mailer->statusUpdated($result['order'], $result['history']);
                }

                Notification::make()
                    ->title($result['inventoryReview'] ? 'Payment recorded; inventory review required' : 'Manual payment confirmed')
                    ->body($result['inventoryReview']
                        ? 'The payment is paid, but the order remains at Order Received until stock is reviewed.'
                        : 'The order moved to Payment Confirmed and inventory was committed.')
                    ->status($result['inventoryReview'] ? 'warning' : 'success')
                    ->send();
            });
    }

    public static function assignDelivery(): Action
    {
        return Action::make('assignDelivery')
            ->label('Assign Delivery Person')
            ->icon('heroicon-o-truck')
            ->color('info')
            ->visible(fn (): bool => auth()->user()?->can('update_order') ?? false)
            ->schema([
                TextInput::make('delivery_person_name')->label('Delivery person name')->required()->maxLength(120)
                    ->default(fn (Order $record): string => (string) $record->delivery_person_name),
                TextInput::make('delivery_person_phone')->label('Delivery person phone')->tel()->required()->maxLength(32)
                    ->default(fn (Order $record): string => (string) $record->delivery_person_phone),
                Textarea::make('internal_note')->label('Internal delivery note')->rows(2),
            ])
            ->action(function (Order $record, array $data): void {
                abort_unless(auth()->user()?->can('update_order') ?? false, 403);
                $name = trim((string) ($data['delivery_person_name'] ?? ''));
                $phone = trim((string) ($data['delivery_person_phone'] ?? ''));
                if ($name === '' || ! preg_match('/^[+0-9][0-9\s().-]{6,31}$/', $phone)) {
                    throw ValidationException::withMessages(['delivery_person_phone' => 'Enter a name and a valid delivery phone number.']);
                }

                DB::transaction(function () use ($record, $name, $phone, $data): void {
                    $locked = Order::query()->lockForUpdate()->findOrFail($record->id);
                    $locked->update(['delivery_person_name' => $name, 'delivery_person_phone' => $phone]);
                    $note = trim((string) ($data['internal_note'] ?? ''));
                    $locked->histories()->create([
                        'status' => $locked->status,
                        'public_note' => null,
                        'internal_note' => "Delivery person assigned: {$name} ({$phone})".($note !== '' ? ". {$note}" : ''),
                        'changed_by' => auth()->id(),
                    ]);
                });

                Notification::make()->success()->title('Delivery person assigned')->send();
            });
    }

    public static function updateArtistBooking(): Action
    {
        return Action::make('updateArtistBooking')
            ->label('Update Artist Booking')
            ->icon('heroicon-o-musical-note')
            ->color('warning')
            ->visible(fn (Order $record): bool => (bool) $record->artist_id
                && (bool) $record->servicePackage?->requiresArtist()
                && (auth()->user()?->can('manage_artist_bookings') ?? false))
            ->schema([
                Select::make('artist_booking_status')->label('Artist booking status')->required()
                    ->options([
                        ArtistBookingStatus::Pending->value => 'Pending',
                        ArtistBookingStatus::Confirmed->value => 'Confirmed',
                        ArtistBookingStatus::Declined->value => 'Declined',
                    ])
                    ->default(fn (Order $record): string => $record->artist_booking_status->value),
                Textarea::make('internal_note')->label('Booking note')->required()->rows(3),
            ])
            ->action(function (Order $record, array $data): void {
                abort_unless(auth()->user()?->can('manage_artist_bookings') ?? false, 403);
                $status = ArtistBookingStatus::tryFrom((string) ($data['artist_booking_status'] ?? ''));
                $note = trim((string) ($data['internal_note'] ?? ''));
                if (! $status || $status === ArtistBookingStatus::NotRequired || $note === '') {
                    throw ValidationException::withMessages(['artist_booking_status' => 'Choose a valid booking status and add a booking note.']);
                }

                DB::transaction(function () use ($record, $status, $note): void {
                    $locked = Order::query()->lockForUpdate()->findOrFail($record->id);
                    // Serialize confirmations for the same artist so two concurrent
                    // requests cannot both pass the same-date availability check.
                    $artist = $locked->artist_id
                        ? Artist::query()->with('unavailabilities')->lockForUpdate()->find($locked->artist_id)
                        : null;
                    if (! $artist || ! $locked->servicePackage?->requiresArtist()) {
                        throw ValidationException::withMessages(['artist_booking_status' => 'Only VIP/VVIP orders with an assigned artist can update an artist booking.']);
                    }
                    $assigned = $locked->occasion?->artists()->whereKey($artist->id)->exists() ?? false;
                    $serviceOffered = $artist->serviceOffers()->with('service')
                        ->where('is_active', true)
                        ->whereHas('service', fn ($query) => $query->active())
                        ->get()
                        ->contains(fn ($offer): bool => $locked->artist_service_id
                            ? (int) $offer->artist_service_id === (int) $locked->artist_service_id
                            : ($locked->artist_service_reference
                                ? hash_equals((string) $offer->service->slug, (string) $locked->artist_service_reference)
                                : strcasecmp((string) $offer->service->name, (string) $locked->artist_service) === 0));
                    if (! $assigned || ! $serviceOffered) {
                        throw ValidationException::withMessages(['artist_booking_status' => 'The artist or service is no longer assigned to this occasion. Review the order before updating the booking.']);
                    }

                    if ($status === ArtistBookingStatus::Confirmed) {
                        $date = $locked->delivery_date?->toDateString();
                        $unavailable = ! $artist->is_available || ! $date
                            || $artist->unavailabilities()->whereDate('unavailable_date', $date)->exists();
                        $conflict = $date && $artist->orders()->whereKeyNot($locked->id)
                            ->whereDate('delivery_date', $date)
                            ->whereIn('artist_booking_status', [ArtistBookingStatus::Pending->value, ArtistBookingStatus::Confirmed->value])
                            ->where('status', '!=', OrderStatus::Cancelled->value)
                            ->exists();
                        if ($unavailable || $conflict) {
                            throw ValidationException::withMessages(['artist_booking_status' => 'This artist is unavailable or already booked on the delivery date.']);
                        }
                    }

                    $locked->update(['artist_booking_status' => $status]);
                    $locked->histories()->create([
                        'status' => $locked->status,
                        'public_note' => match ($status) {
                            ArtistBookingStatus::Confirmed => 'Your artist booking has been confirmed.',
                            ArtistBookingStatus::Declined => 'The selected artist could not be confirmed. Our team will contact you about alternatives.',
                            default => 'Your artist booking is being reviewed.',
                        },
                        'internal_note' => "Artist booking changed to {$status->value}: {$note}",
                        'changed_by' => auth()->id(),
                    ]);
                });

                Notification::make()->success()->title('Artist booking updated')->send();
            });
    }

    private static function canConfirmPayment(): bool
    {
        $user = auth()->user();

        return (bool) $user && $user->can('update_order') && $user->can('advance_order_stage');
    }
}
