<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ChapaWebhookCallResource\Pages;
use App\Models\ChapaWebhookCall;
use App\Services\ChapaWebhookService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ChapaWebhookCallResource extends Resource
{
    protected static ?string $model = ChapaWebhookCall::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'event';

    public static function getNavigationLabel(): string
    {
        return 'Chapa Webhooks';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Chapa webhook audit')->tabs([
                Tabs\Tab::make('Delivery')->columns(2)->schema([
                    TextEntry::make('order.order_number')->label('Order'),
                    TextEntry::make('event'),
                    TextEntry::make('webhook_type')->label('Resource'),
                    TextEntry::make('provider_status')->label('Chapa status'),
                    TextEntry::make('processing_status')->badge()->color(fn (string $state): string => self::statusColor($state)),
                    TextEntry::make('http_status')->label('HTTP response'),
                    TextEntry::make('signature_valid')->label('Signature')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Valid' : 'Invalid')->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                    TextEntry::make('signature_method')->label('Authentication'),
                    TextEntry::make('mode'),
                    TextEntry::make('delivery_count')->label('Identical deliveries'),
                    TextEntry::make('reverification_count')->label('Admin re-verifications'),
                    TextEntry::make('merchant_reference'),
                    TextEntry::make('chapa_reference'),
                    TextEntry::make('first_received_at')->dateTime('M d, Y · H:i:s'),
                    TextEntry::make('last_received_at')->dateTime('M d, Y · H:i:s'),
                    TextEntry::make('last_reverified_at')->dateTime('M d, Y · H:i:s'),
                    TextEntry::make('processed_at')->dateTime('M d, Y · H:i:s'),
                    TextEntry::make('error_message')->columnSpanFull(),
                ]),
                Tabs\Tab::make('Request')->schema([
                    self::payloadEntry('request_payload', 'Sanitized webhook payload'),
                    TextEntry::make('ip_address')->label('IP address'),
                    TextEntry::make('user_agent')->label('User agent')->columnSpanFull(),
                    TextEntry::make('payload_hash')->label('Raw-body SHA-256')->columnSpanFull(),
                ]),
                Tabs\Tab::make('Verification')->schema([
                    self::payloadEntry('verification_payload', 'Independent Chapa verification'),
                ]),
                Tabs\Tab::make('Result')->schema([
                    self::payloadEntry('processed_payload', 'Processed order and transaction state'),
                    self::payloadEntry('response_payload', 'HTTP response returned for this delivery'),
                ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('first_received_at')->label('First received')->dateTime('M d, Y · H:i:s')->sortable(),
            TextColumn::make('order.order_number')->label('Order')->searchable()->sortable(),
            TextColumn::make('event')->searchable()->sortable(),
            TextColumn::make('provider_status')->label('Chapa status')->badge()->toggleable(),
            TextColumn::make('processing_status')->badge()->color(fn (string $state): string => self::statusColor($state))->sortable(),
            TextColumn::make('signature_valid')->label('Signature')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Valid' : 'Invalid')->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            TextColumn::make('delivery_count')->label('Deliveries')->numeric()->sortable(),
            TextColumn::make('http_status')->label('HTTP')->sortable(),
            TextColumn::make('mode')->toggleable(),
            TextColumn::make('merchant_reference')->searchable()->toggleable(),
            TextColumn::make('last_received_at')->label('Last received')->dateTime('M d, Y · H:i:s')->sortable()->toggleable(),
        ])->filters([
            SelectFilter::make('event')->options([
                'charge.success' => 'charge.success',
                'charge.refunded' => 'charge.refunded',
                'charge.reversed' => 'charge.reversed',
                'charge.failed/cancelled' => 'charge.failed/cancelled',
                'payment.success' => 'payment.success',
                'payment.failed' => 'payment.failed',
                'payment.cancelled' => 'payment.cancelled',
                'payment.incomplete' => 'payment.incomplete',
                'payment.auth_needed' => 'payment.auth_needed',
                'payment.blocked' => 'payment.blocked',
            ]),
            SelectFilter::make('processing_status')->options([
                'received' => 'Received',
                'processing' => 'Processing',
                'processed' => 'Processed',
                'pending' => 'Verification pending',
                'failed' => 'Failed',
                'rejected' => 'Rejected',
                'ignored' => 'Ignored',
            ]),
            SelectFilter::make('signature_valid')->options([1 => 'Valid', 0 => 'Invalid']),
            SelectFilter::make('mode')->options(['test' => 'Test', 'live' => 'Live']),
        ])->defaultSort('first_received_at', 'desc')->recordActions([
            ViewAction::make(),
            self::reverifyAction(),
        ]);
    }

    public static function reverifyAction(): Action
    {
        return Action::make('reverify')
            ->label('Re-verify with Chapa')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription('Call Chapa again using this audit record’s saved payment reference and event. The verified result and processed order state will replace the current verification details in this audit record.')
            ->visible(fn (ChapaWebhookCall $record): bool => Gate::allows('reverify', $record)
                && (filled($record->merchant_reference) || filled($record->chapa_reference)))
            ->action(function (ChapaWebhookCall $record): void {
                Gate::authorize('reverify', $record);
                $response = app(ChapaWebhookService::class)->reverify($record);
                $body = $response->getData(true);
                $successful = $response->getStatusCode() < 400;
                Notification::make()
                    ->title($successful ? 'Chapa verification completed' : 'Chapa verification did not complete')
                    ->body($body['message'] ?? 'Review the updated audit record.')
                    ->status($successful ? 'success' : 'danger')
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChapaWebhookCalls::route('/'),
            'view' => Pages\ViewChapaWebhookCall::route('/{record}'),
        ];
    }

    private static function payloadEntry(string $field, string $label): ViewEntry
    {
        return ViewEntry::make($field)
            ->label($label)
            ->view('filament.chapa-webhook-call.payload')
            ->columnSpanFull();
    }

    private static function statusColor(string $status): string
    {
        return match ($status) {
            'processed', 'ignored' => 'success',
            'pending', 'processing', 'received' => 'warning',
            'failed', 'rejected' => 'danger',
            default => 'gray',
        };
    }
}
