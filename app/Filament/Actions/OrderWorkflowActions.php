<?php

namespace App\Filament\Actions;

use App\Enums\OrderStatus;
use App\Mail\OrderStatusUpdated;
use App\Models\Order;
use App\Models\TestimonialShowcase;
use App\Services\MediaUploader;
use App\Services\OrderWorkflow;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class OrderWorkflowActions
{
    public static function advanceStage(): Action
    {
        return Action::make('advanceStage')
            ->label(fn (Order $record): string => 'Advance to '.($record->status->next()?->label() ?? 'next stage'))
            ->icon('heroicon-o-arrow-right-circle')
            ->color('primary')
            ->visible(fn (Order $record): bool => $record->status->next() !== null && (auth()->user()?->can('advance_order_stage') ?? false))
            ->schema([
                Textarea::make('public_note')->label('Customer-facing note')
                    ->default(fn (Order $record): ?string => $record->status->next()?->publicNote())
                    ->required()->rows(3),
                Textarea::make('internal_note')->rows(3),
                Toggle::make('notify_customer')->label('Email the customer')->default(false),
            ])
            ->action(function (Order $record, array $data): void {
                $history = app(OrderWorkflow::class)->advance(
                    $record,
                    $data['public_note'] ?? null,
                    $data['internal_note'] ?? null,
                    auth()->id(),
                );

                if ($data['notify_customer'] ?? false) {
                    Mail::to($record->buyer_email)->send(new OrderStatusUpdated($record->fresh(), $history));
                }

                Notification::make()->success()->title('Order moved to '.$record->fresh()->status->label())->send();
            });
    }

    public static function uploadProof(): Action
    {
        return Action::make('uploadDeliveryProof')
            ->label('Upload Delivery & Reaction Proof')
            ->icon('heroicon-o-camera')
            ->color('warning')
            ->visible(fn (): bool => auth()->user()?->can('upload_delivery_proof') ?? false)
            ->schema([
                FileUpload::make('proof_media_paths')->label('Photos or videos')->multiple()->required()->maxFiles(6)
                    ->disk('public')->directory('proof')->maxSize(81920)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime'])
                    ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'proof'))
                    ->helperText('Images are resized and compressed with GD. Maximum: 8 MB per image or 80 MB per video.')
                    ->columnSpanFull(),
                Toggle::make('publish_to_showcase')->label('Publish to Captured Moments Showcase')->live()->default(false),
                TextInput::make('showcase_title')->label('Showcase title')
                    ->default(fn (Order $record): string => 'A Kima surprise · '.$record->order_number)
                    ->required(fn (Get $get): bool => (bool) $get('publish_to_showcase')),
                Textarea::make('showcase_quote')->label('Customer quote')
                    ->required(fn (Get $get): bool => (bool) $get('publish_to_showcase'))->rows(3),
                Toggle::make('approve_showcase')->label('Approve for public display')->default(true)
                    ->visible(fn (Get $get): bool => (bool) $get('publish_to_showcase')),
            ])
            ->action(function (Order $record, array $data): void {
                DB::transaction(function () use ($record, $data): void {
                    $newPaths = array_values($data['proof_media_paths'] ?? []);
                    $record->proof_media_paths = array_values(array_unique([
                        ...($record->proof_media_paths ?? []), ...$newPaths,
                    ]));
                    $record->save();

                    $record->histories()->create([
                        'status' => $record->status,
                        'public_note' => 'New delivery or reaction proof has been added.',
                        'internal_note' => 'Proof uploaded by '.auth()->user()?->name,
                        'changed_by' => auth()->id(),
                    ]);

                    if ($data['publish_to_showcase'] ?? false) {
                        $mediaPath = $newPaths[0];
                        TestimonialShowcase::updateOrCreate(['order_id' => $record->id], [
                            'title' => $data['showcase_title'],
                            'customer_name' => $record->buyer_name,
                            'customer_location' => $record->buyer_country,
                            'recipient_city' => $record->delivery_city,
                            'surprise_tier' => $record->package?->tier_level ?? 'standard',
                            'artist_id' => $record->artist_id,
                            'quote' => $data['showcase_quote'],
                            'rating' => 5,
                            'media_type' => preg_match('/\.(mp4|mov)$/i', $mediaPath) ? 'video' : 'photo',
                            'media_path' => $mediaPath,
                            'is_featured' => false,
                            'is_approved' => (bool) ($data['approve_showcase'] ?? true),
                        ]);
                    }
                });

                Notification::make()->success()->title('Delivery proof saved successfully')->send();
            });
    }

    public static function updateCosts(): Action
    {
        return Action::make('updateCosts')
            ->label('Update Actual Costs')
            ->icon('heroicon-o-calculator')
            ->visible(fn (): bool => auth()->user()?->can('update_order') ?? false)
            ->schema(self::costSchema())
            ->action(function (Order $record, array $data): void {
                $record->update(Arr::only($data, [
                    'cost_gift_procurement', 'cost_artist_payout', 'cost_logistics', 'cost_packaging_other',
                ]));

                Notification::make()->success()->title('Profitability updated')
                    ->body('Net profit: '.$record->currency.' '.number_format($record->netProfit(), 2).' · Margin: '.$record->profitMargin().'%')
                    ->send();
            });
    }

    public static function cancelOrder(): Action
    {
        return Action::make('cancelOrder')
            ->label('Cancel Order')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Order $record): bool => ! in_array($record->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)
                && (auth()->user()?->can('update_order') ?? false))
            ->requiresConfirmation()
            ->modalDescription('Cancelling does not issue a payment refund. Complete any refund separately with Chapa.')
            ->schema([
                Textarea::make('internal_note')->required()->rows(3),
                Toggle::make('notify_customer')->default(true),
            ])
            ->action(function (Order $record, array $data): void {
                $history = DB::transaction(function () use ($record, $data) {
                    $locked = Order::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

                    return app(OrderWorkflow::class)->transition(
                        $locked, OrderStatus::Cancelled, null, $data['internal_note'], auth()->id(),
                    );
                });

                if ($data['notify_customer'] ?? false) {
                    Mail::to($record->buyer_email)->send(new OrderStatusUpdated($record->fresh(), $history));
                }

                Notification::make()->warning()->title('Order cancelled')->send();
            });
    }

    public static function costSchema(): array
    {
        $costFields = [
            TextInput::make('cost_gift_procurement')->label('Gift procurement')->default(0),
            TextInput::make('cost_artist_payout')->label('Artist payout')->default(0),
            TextInput::make('cost_logistics')->label('Logistics')->default(0),
            TextInput::make('cost_packaging_other')->label('Packaging & other')->default(0),
        ];

        foreach ($costFields as $field) {
            $field->numeric()->minValue(0)->required()->live()->default(fn (Order $record): float => (float) $record->{$field->getName()});
        }

        return [
            ...$costFields,
            Placeholder::make('net_profit_preview')->label('Live net profit')
                ->content(fn (Get $get, Order $record): string => self::profitPreview($get, $record, false)),
            Placeholder::make('margin_preview')->label('Live profit margin')
                ->content(fn (Get $get, Order $record): string => self::profitPreview($get, $record, true)),
        ];
    }

    private static function profitPreview(Get $get, Order $record, bool $margin): string
    {
        $cost = (float) $get('cost_gift_procurement') + (float) $get('cost_artist_payout')
            + (float) $get('cost_logistics') + (float) $get('cost_packaging_other');
        $total = (float) $record->total_amount;
        $profit = $total - $cost;

        if ($margin) {
            return $total > 0 ? number_format($profit / $total * 100, 2).'%' : '0.00%';
        }

        return $record->currency.' '.number_format($profit, 2);
    }
}
