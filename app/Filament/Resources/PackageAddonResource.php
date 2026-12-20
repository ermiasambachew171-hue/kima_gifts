<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PackageAddonResource\Pages;
use App\Models\PackageAddon;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PackageAddonResource extends Resource
{
    protected static ?string $model = PackageAddon::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-plus-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            Textarea::make('description')->required()->rows(3)->columnSpanFull(),
            TextInput::make('price_etb')->numeric()->minValue(0)->required(),
            TextInput::make('price_usd')->numeric()->minValue(0)->required(),
            CheckboxList::make('applicable_tiers')->options(['standard' => 'Standard', 'vip' => 'VIP', 'vvip' => 'VVIP'])->columns(3)->required(),
            Toggle::make('is_active')->default(true),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    Textarea::make('description_am')->label('Description (Amharic)')->rows(3)->columnSpanFull(),
                ])->columns(2)->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('price_etb')->money('ETB'),
            TextColumn::make('price_usd')->money('USD'),
            TextColumn::make('applicable_tiers')->badge()->formatStateUsing(fn ($state): string => is_array($state) ? implode(', ', $state) : (string) $state),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePackageAddons::route('/')];
    }
}
