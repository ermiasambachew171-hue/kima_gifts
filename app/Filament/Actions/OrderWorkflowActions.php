<?php

namespace App\Filament\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\TestimonialShowcase;
use App\Services\CustomerMailer;
use App\Services\MediaUploader;
use App\Services\OrderWorkflow;
use App\Services\ProofUploadRegistry;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

class OrderWorkflowActions
{
    public static function advanceStage(): Action
    {
        return Action::make('advanceStage')
            ->label(fn (Order $record): string => 'Advance to '.($record->status->next()?->label() ?? 'next stage'))
            ->icon('heroicon-o-arrow-right-circle')
            ->color('primary')
            ->visible(fn (Order $record): bool => $record->status->next() !== null && (auth()->user()?->can('advance_order_stage') ?? false))
            ->modalDescription(fn (Order $record): string => 'Guided sequence: '.collect(OrderStatus::trackingStages())->map(fn (OrderStatus $status): string => $status->label())->implode(' → ').'. Only '.$record->status->next()?->label().' can be submitted from the current stage; use Cancel Order separately if needed.')
            ->modalSubmitActionLabel(fn (Order $record): string => 'Move to '.$record->status->next()?->label())
            ->schema([
                Textarea::make('public_note')->label('Customer-facing note')
                    ->default(fn (Order $record): ?string => $record->status->next()?->publicNote())
                    ->required()->rows(3),
                Textarea::make('internal_note')->rows(3),
                Toggle::make('notify_customer')->label('Email the customer')
                    ->default(fn (Order $record): bool => $record->status->next() === OrderStatus::OrderAccepted)
                    ->helperText('Order acceptance is emailed by default. You can turn this off for any transition.'),
            ])
            ->action(function (Order $record, array $data): void {
                abort_unless(auth()->user()?->can('advance_order_stage') ?? false, 403);
                $history = app(OrderWorkflow::class)->advance(
                    $record,
                    $data['public_note'] ?? null,
                    $data['internal_note'] ?? null,
                    auth()->id(),
                );

                if ($data['notify_customer'] ?? false) {
                    app(CustomerMailer::class)->statusUpdated($record->fresh(), $history);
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
            ->fillForm(fn (Order $record): array => [
                'proof_media_paths' => [],
                'publish_to_showcase' => false,
                'showcase_title' => 'A Kima surprise · '.$record->order_number,
                'showcase_quote' => '',
                'showcase_consent' => false,
            ])
            ->schema([
                FileUpload::make('proof_media_paths')->label('Photos or videos')->multiple()->required()->maxFiles(6)
                    ->disk('local')->directory('proof')->maxSize(81920)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime'])
                    ->preventFilePathTampering(
                        allowFilePathUsing: fn (string $file, Order $record): bool => app(ProofUploadRegistry::class)->allows($record, $file),
                    )
                    ->saveUploadedFileUsing(function (TemporaryUploadedFile $file, Order $record): string {
                        try {
                            return app(ProofUploadRegistry::class)->store($file, $record);
                        } catch (InvalidArgumentException $exception) {
                            throw ValidationException::withMessages(['proof_media_paths' => $exception->getMessage()]);
                        } catch (RuntimeException $exception) {
                            report($exception);
                            throw ValidationException::withMessages(['proof_media_paths' => 'The file could not be stored. Please try again.']);
                        }
                    })
                    ->helperText('Private delivery proof. Images are resized and compressed with GD. Maximum: 8 MB per image or 80 MB per video.')
                    ->columnSpanFull(),
                Toggle::make('publish_to_showcase')->label('Approve and publish to Captured Moments Showcase')->live()->default(false)
                    ->helperText('Creates a separate public copy of the first proof file. The original delivery proof remains private.'),
                TextInput::make('showcase_title')->label('Showcase title')
                    ->default(fn (Order $record): string => 'A Kima surprise · '.$record->order_number)
                    ->required(fn (Get $get): bool => (bool) $get('publish_to_showcase')),
                Textarea::make('showcase_quote')->label('Customer quote')
                    ->required(fn (Get $get): bool => (bool) $get('publish_to_showcase'))->rows(3),
                Toggle::make('showcase_consent')->label('Confirm explicit customer consent for public media, name, quote, and location')
                    ->accepted(fn (Get $get): bool => (bool) $get('publish_to_showcase'))
                    ->visible(fn (Get $get): bool => (bool) $get('publish_to_showcase'))
                    ->columnSpanFull(),
            ])
            ->action(function (Order $record, array $data): void {
                abort_unless(auth()->user()?->can('upload_delivery_proof') ?? false, 403);
                $publish = (bool) ($data['publish_to_showcase'] ?? false);
                $submittedPaths = $data['proof_media_paths'] ?? [];
                if (! is_array($submittedPaths)) {
                    throw ValidationException::withMessages(['proof_media_paths' => 'Upload between one and six proof files.']);
                }
                $newPaths = array_values($submittedPaths);
                if (count($newPaths) < 1 || count($newPaths) > 6) {
                    throw ValidationException::withMessages(['proof_media_paths' => 'Upload between one and six proof files.']);
                }
                app(ProofUploadRegistry::class)->validate($record, $newPaths);
                if ($publish && ! ($data['showcase_consent'] ?? false)) {
                    throw ValidationException::withMessages([
                        'showcase_consent' => 'Explicit customer consent is required before public showcase publication.',
                    ]);
                }

                DB::transaction(function () use ($record, $data, $publish, $newPaths): void {
                    $locked = Order::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                    $locked->proof_media_paths = array_values(array_unique([
                        ...($locked->proof_media_paths ?? []), ...$newPaths,
                    ]));
                    $locked->save();

                    $internalNote = 'Proof uploaded by '.auth()->user()?->name;
                    if ($publish) {
                        $internalNote .= '; public showcase consent and approval confirmed by '.auth()->user()?->name;
                    }
                    $locked->histories()->create([
                        'status' => $locked->status,
                        'public_note' => 'New delivery or reaction proof has been added.',
                        'internal_note' => $internalNote,
                        'changed_by' => auth()->id(),
                    ]);

                    if ($publish) {
                        $mediaPath = app(MediaUploader::class)->copyProofToShowcase($newPaths[0]);
                        TestimonialShowcase::updateOrCreate(['order_id' => $locked->id], [
                            'title' => $data['showcase_title'],
                            'customer_name' => $locked->buyer_name,
                            'customer_location' => $locked->buyer_country,
                            'recipient_city' => $locked->delivery_city,
                            'surprise_tier' => $locked->servicePackage?->tier_level ?? 'standard',
                            'artist_id' => $locked->artist_id,
                            'quote' => $data['showcase_quote'],
                            'rating' => 5,
                            'media_type' => preg_match('/\.(mp4|mov)$/i', $mediaPath) ? 'video' : 'photo',
                            'media_path' => $mediaPath,
                            'is_featured' => false,
                            'is_approved' => true,
                        ]);
                    }
                });

                app(ProofUploadRegistry::class)->forget($record, $newPaths);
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
            ->modalDescription('Cancelling restocks committed inventory once. It does not issue a payment refund; complete any refund separately with Chapa.')
            ->schema([
                Textarea::make('public_note')->label('Customer-facing note (optional)')
                    ->default(OrderStatus::Cancelled->publicNote())->rows(3),
                Textarea::make('internal_note')->label('Cancellation reason (internal audit note)')->required()->rows(3),
                Toggle::make('notify_customer')->label('Email the customer')->default(true),
            ])
            ->action(function (Order $record, array $data): void {
                abort_unless(auth()->user()?->can('update_order') ?? false, 403);
                $history = DB::transaction(function () use ($record, $data) {
                    $locked = Order::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

                    return app(OrderWorkflow::class)->transition(
                        $locked,
                        OrderStatus::Cancelled,
                        $data['public_note'] ?? OrderStatus::Cancelled->publicNote(),
                        $data['internal_note'],
                        auth()->id(),
                    );
                });

                if ($data['notify_customer'] ?? false) {
                    app(CustomerMailer::class)->statusUpdated($record->fresh(), $history);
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
