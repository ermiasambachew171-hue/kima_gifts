<?php

namespace App\Filament\Resources;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Actions\OrderQuickActions;
use App\Filament\Actions\OrderWorkflowActions;
use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Resources\OrderResource\RelationManagers\HistoriesRelationManager;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static string|UnitEnum|null $navigationGroup = 'Operations';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'order_number';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Order management')->tabs([
                Tabs\Tab::make('Buyer')->columns(2)->schema([
                    TextInput::make('order_number')->disabled()->dehydrated(false),
                    Select::make('buyer_mode')->options(['diaspora' => 'Diaspora', 'local' => 'Local'])->required(),
                    TextInput::make('buyer_name')->required(),
                    TextInput::make('buyer_email')->email()->required(),
                    TextInput::make('buyer_phone')->tel()->required(),
                    TextInput::make('buyer_country')->required(),
                ]),
                Tabs\Tab::make('Recipient & delivery')->columns(2)->schema([
                    TextInput::make('recipient_name')->required(),
                    TextInput::make('recipient_phone')->tel()->required(),
                    TextInput::make('delivery_city')->required(),
                    TextInput::make('sub_city')->required(),
                    TextInput::make('nearby_landmark'),
                    DatePicker::make('delivery_date')->required(),
                    TextInput::make('delivery_time_window')->required(),
                    Textarea::make('delivery_address')->rows(2),
                    Textarea::make('greeting_card_message')->rows(3),
                    Textarea::make('special_instructions')->rows(3)->columnSpanFull(),
                ]),
                Tabs\Tab::make('Fulfillment & payment')->columns(2)->schema([
                    Select::make('occasion_id')->relationship('occasion', 'name')->disabled()->dehydrated(false),
                    Select::make('surprise_package_id')->relationship('package', 'name')->disabled()->dehydrated(false)
                        ->helperText('The exact gift bundle selected through occasion checkout.'),
                    Select::make('service_package_id')->relationship('servicePackage', 'name')->disabled()->dehydrated(false)
                        ->helperText('Independent Standard, VIP, or VVIP tier; its fee is stored on the order.'),
                    TextInput::make('subtotal')->label('Gifts subtotal')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('package_fee')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('service_fee')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('artist_fee')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('delivery_fee')->label('Total delivery')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('bundle_delivery_fee')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('service_delivery_fee')->label('Tier delivery / equipment')->numeric()->disabled()->dehydrated(false),
                    Select::make('artist_id')->relationship('artist', 'name')->disabled()->dehydrated(false)
                        ->helperText('Required for VIP/VVIP and always null for Standard. Artist availability is rechecked by checkout and booking actions.'),
                    Select::make('artist_booking_status')->options(['not_required' => 'Not required', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'declined' => 'Declined'])->disabled()->dehydrated(false)
                        ->helperText('Derived from the service tier at checkout. VIP/VVIP booking changes use the audited artist-booking action.'),
                    TextInput::make('artist_service')->disabled()->dehydrated(false),
                    TextInput::make('artist_service_reference')->label('Service reference')->disabled()->dehydrated(false),
                    Select::make('assigned_staff_id')->relationship('assignedStaff', 'name')->searchable()->preload(),
                    TextInput::make('delivery_person_name'),
                    TextInput::make('delivery_person_phone')->tel(),
                    Select::make('status')->options(self::statusOptions())->disabled()->dehydrated(false),
                    Select::make('payment_status')->options(self::paymentOptions())->disabled()->dehydrated(false)
                        ->helperText('Read-only here: use the manual-confirmation quick action or independently verified Chapa/refund processing.'),
                    TextInput::make('payment_gateway')->disabled()->dehydrated(false),
                    TextInput::make('payment_reference')->disabled()->dehydrated(false),
                    TextInput::make('paid_at')->disabled()->dehydrated(false),
                    Select::make('currency')->options(['ETB' => 'ETB', 'USD' => 'USD'])->disabled()->dehydrated(false),
                    TextInput::make('total_amount')->numeric()->disabled()->dehydrated(false),
                    TextInput::make('chapa_tx_ref')->disabled()->dehydrated(false),
                    TextInput::make('chapa_reference')->disabled()->dehydrated(false),
                ]),
                Tabs\Tab::make('Tracking')->schema([
                    ViewField::make('tracking_timeline')
                        ->hiddenLabel()->view('filament.orders.tracking-timeline')->dehydrated(false)->columnSpanFull(),
                ]),
                Tabs\Tab::make('Profitability')->columns(2)->schema(OrderWorkflowActions::costSchema()),
            ])->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Order details')->tabs([
                Tabs\Tab::make('Buyer')->columns(2)->schema([
                    TextEntry::make('order_number'), TextEntry::make('buyer_mode'),
                    TextEntry::make('buyer_name'), TextEntry::make('buyer_email'),
                    TextEntry::make('buyer_phone'), TextEntry::make('buyer_country'),
                    TextEntry::make('created_at')->dateTime('M d, Y · H:i'),
                    TextEntry::make('status')->badge()->formatStateUsing(fn ($state): string => self::statusLabel($state))->color(fn ($state): string => self::statusColor($state)),
                ]),
                Tabs\Tab::make('Recipient & delivery')->columns(2)->schema([
                    TextEntry::make('recipient_name'), TextEntry::make('recipient_phone'),
                    TextEntry::make('delivery_city'), TextEntry::make('sub_city'),
                    TextEntry::make('nearby_landmark'), TextEntry::make('delivery_date')->date('M d, Y'),
                    TextEntry::make('delivery_time_window'),
                    TextEntry::make('delivery_address')->columnSpanFull(),
                    TextEntry::make('greeting_card_message')->columnSpanFull(),
                    TextEntry::make('special_instructions')->columnSpanFull(),
                ]),
                Tabs\Tab::make('Fulfillment & payment')->columns(2)->schema([
                    TextEntry::make('occasion.name')->label('Occasion'),
                    TextEntry::make('package.name')->label('Gift bundle'), TextEntry::make('servicePackage.name')->label('Service tier'),
                    TextEntry::make('subtotal')->label('Gifts subtotal')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('package_fee')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('service_fee')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('artist_fee')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('delivery_fee')->label('Total delivery')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('bundle_delivery_fee')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('service_delivery_fee')->label('Tier delivery / equipment')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('artist.name'),
                    TextEntry::make('artist_booking_status')->badge(),
                    TextEntry::make('artist_service'),
                    TextEntry::make('artist_service_reference')->label('Service reference'),
                    TextEntry::make('assignedStaff.name'), TextEntry::make('delivery_person_name'),
                    TextEntry::make('delivery_person_phone'), TextEntry::make('payment_status')->badge(),
                    TextEntry::make('payment_gateway')->badge(), TextEntry::make('payment_reference'),
                    TextEntry::make('paid_at')->dateTime('M d, Y · H:i'),
                    TextEntry::make('currency'), TextEntry::make('total_amount')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('chapa_tx_ref'), TextEntry::make('chapa_reference'),
                ]),
                Tabs\Tab::make('Profitability')->columns(2)->schema([
                    TextEntry::make('cost_gift_procurement')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('cost_artist_payout')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('cost_logistics')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('cost_packaging_other')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2)),
                    TextEntry::make('net_profit')->state(fn (Order $record): string => $record->currency.' '.number_format($record->netProfit(), 2)),
                    TextEntry::make('profit_margin')->state(fn (Order $record): string => $record->profitMargin().'%'),
                ]),
                Tabs\Tab::make('Tracking')->schema([
                    ViewEntry::make('tracking_timeline')
                        ->hiddenLabel()->view('filament.orders.tracking-timeline')->columnSpanFull(),
                ]),
                Tabs\Tab::make('Delivery proof')->schema([
                    ViewEntry::make('proof_media_paths')->view('filament.orders.proof-media')->columnSpanFull(),
                ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('order_number')->searchable()->sortable()->description(fn (Order $record): string => $record->buyer_name),
            TextColumn::make('recipient_name')->searchable()->toggleable(),
            TextColumn::make('occasion.name')->label('Occasion')->searchable()->sortable(),
            TextColumn::make('package.name')->label('Gift bundle')->searchable()->toggleable(),
            TextColumn::make('servicePackage.name')->label('Tier')->searchable()->toggleable(),
            TextColumn::make('delivery_city')->searchable()->sortable(),
            TextColumn::make('delivery_date')->date('M d, Y')->sortable(),
            TextColumn::make('total_amount')->formatStateUsing(fn ($state, Order $record): string => $record->currency.' '.number_format((float) $state, 2))->sortable(),
            TextColumn::make('payment_status')->badge()->formatStateUsing(fn ($state): string => self::paymentLabel($state))->color(fn ($state): string => self::paymentColor($state)),
            TextColumn::make('payment_gateway')->badge()->toggleable(),
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state): string => self::statusLabel($state))->color(fn ($state): string => self::statusColor($state)),
            TextColumn::make('artist_booking_status')->badge()->toggleable(),
            TextColumn::make('created_at')->dateTime('M d, Y')->sortable()->toggleable(),
        ])->filters([
            SelectFilter::make('status')->options(self::statusOptions()),
            SelectFilter::make('payment_status')->options(self::paymentOptions()),
            SelectFilter::make('currency')->options(['ETB' => 'ETB', 'USD' => 'USD']),
            SelectFilter::make('artist_booking_status')->options(['not_required' => 'Not required', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'declined' => 'Declined']),
        ])->defaultSort('created_at', 'desc')->recordActions([
            ActionGroup::make([
                ViewAction::make(),
                EditAction::make(),
                OrderQuickActions::confirmManualPayment(),
                OrderWorkflowActions::advanceStage(),
                OrderQuickActions::assignDelivery(),
                OrderQuickActions::updateArtistBooking(),
                OrderWorkflowActions::uploadProof(),
                OrderWorkflowActions::cancelOrder(),
            ])->label('Quick actions')->icon('heroicon-o-bolt')->color('gray'),
        ]);
    }

    public static function getRelations(): array
    {
        return [HistoriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }

    public static function statusOptions(): array
    {
        return collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $status): array => [$status->value => $status->label()])->all();
    }

    public static function paymentOptions(): array
    {
        return collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $status): array => [$status->value => $status->label()])->all();
    }

    public static function statusLabel(mixed $state): string
    {
        $status = $state instanceof OrderStatus ? $state : OrderStatus::from((string) $state);

        return $status->label();
    }

    public static function statusColor(mixed $state): string
    {
        $status = $state instanceof OrderStatus ? $state : OrderStatus::from((string) $state);

        return $status->color();
    }

    public static function paymentLabel(mixed $state): string
    {
        $status = $state instanceof PaymentStatus ? $state : PaymentStatus::from((string) $state);

        return $status->label();
    }

    public static function paymentColor(mixed $state): string
    {
        $status = $state instanceof PaymentStatus ? $state : PaymentStatus::from((string) $state);

        return match ($status) {
            PaymentStatus::Paid => 'success',
            PaymentStatus::Failed => 'danger',
            PaymentStatus::Refunded => 'warning',
            PaymentStatus::Pending => 'info',
        };
    }
}
