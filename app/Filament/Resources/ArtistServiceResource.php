<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArtistServiceResource\Pages;
use App\Models\ArtistService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ArtistServiceResource extends Resource
{
    protected static ?string $model = ArtistService::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'Experiences';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(190)->unique(ignoreRecord: true)
                ->helperText('The canonical English name used for booking validation and order history.'),
            TextInput::make('slug')->required()->maxLength(190)->unique(ignoreRecord: true),
            TextInput::make('name_am')->label('Name (Amharic)')->maxLength(190),
            TextInput::make('sort_order')->integer()->minValue(0)->default(0)->required(),
            Toggle::make('is_active')->default(true)->required()
                ->helperText('Inactive services cannot be newly selected or used as a tier default. Existing order snapshots are preserved.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('slug')->searchable()->toggleable(),
            TextColumn::make('offers_count')->counts('offers')->label('Artist offers')->sortable(),
            TextColumn::make('default_for_packages_count')->counts('defaultForPackages')->label('Tier defaults')->sortable(),
            TextColumn::make('sort_order')->sortable()->toggleable(),
            IconColumn::make('is_active')->boolean()->label('Active'),
        ])->recordActions([
            EditAction::make(),
            DeleteAction::make()->before(function (ArtistService $record, DeleteAction $action): void {
                if (! $record->offers()->exists()
                    && ! $record->defaultForPackages()->exists()
                    && ! $record->orders()->exists()) {
                    return;
                }
                Notification::make()
                    ->warning()
                    ->title('This service is still in use')
                    ->body('Deactivate it instead so existing offers, tier defaults, and order snapshots remain intact.')
                    ->send();
                $action->cancel();
            }),
        ])->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageArtistServices::route('/')];
    }
}
