<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerFeedbackResource\Pages;
use App\Models\CustomerFeedback;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CustomerFeedbackResource extends Resource
{
    protected static ?string $model = CustomerFeedback::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';
    protected static string|UnitEnum|null $navigationGroup = 'Operations';
    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $ratings = [1 => '1 · Poor', 2 => '2 · Fair', 3 => '3 · Good', 4 => '4 · Very good', 5 => '5 · Excellent'];

        return $schema->components([
            Select::make('order_id')->relationship('order', 'order_number')->required()->searchable()->preload()->unique(ignoreRecord: true),
            Select::make('product_quality_rating')->options($ratings)->required(),
            Select::make('gift_presentation_rating')->options($ratings)->required(),
            Select::make('delivery_service_rating')->options($ratings)->required(),
            Select::make('surprise_experience_rating')->options($ratings)->required(),
            Select::make('artist_participation_rating')->options($ratings),
            Select::make('overall_rating')->options($ratings)->required(),
            Textarea::make('comment')->rows(4)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('order.order_number')->searchable()->sortable(),
            TextColumn::make('order.buyer_name')->searchable()->toggleable(),
            TextColumn::make('product_quality_rating')->suffix(' ★')->sortable(),
            TextColumn::make('gift_presentation_rating')->suffix(' ★')->toggleable(),
            TextColumn::make('delivery_service_rating')->suffix(' ★')->toggleable(),
            TextColumn::make('surprise_experience_rating')->suffix(' ★')->toggleable(),
            TextColumn::make('overall_rating')->suffix(' ★')->sortable()->color(fn (CustomerFeedback $record): string => $record->overall_rating >= 4 ? 'success' : 'warning'),
            TextColumn::make('created_at')->dateTime('M d, Y')->sortable(),
        ])->defaultSort('created_at', 'desc')->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCustomerFeedback::route('/')];
    }
}
