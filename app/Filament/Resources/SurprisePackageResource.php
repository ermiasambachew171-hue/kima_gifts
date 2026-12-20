<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SurprisePackageResource\Pages;
use App\Models\SurprisePackage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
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

class SurprisePackageResource extends Resource
{
    protected static ?string $model = SurprisePackage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            Select::make('tier_level')->options(['standard' => 'Standard', 'vip' => 'VIP', 'vvip' => 'VVIP'])->required()->unique(ignoreRecord: true),
            TextInput::make('tagline')->required()->columnSpanFull(),
            Textarea::make('description')->required()->rows(4)->columnSpanFull(),
            TextInput::make('price_etb')->numeric()->minValue(0)->required(),
            TextInput::make('price_usd')->numeric()->minValue(0)->required(),
            TagsInput::make('included_services')->required()->columnSpanFull(),
            Toggle::make('requires_artist')->default(false),
            Toggle::make('is_popular')->default(false),
            Toggle::make('is_active')->default(true),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    TextInput::make('tagline_am')->label('Tagline (Amharic)')->columnSpanFull(),
                    Textarea::make('description_am')->label('Description (Amharic)')->rows(4)->columnSpanFull(),
                    KeyValue::make('included_services_am')->label('Included services (Amharic)')
                        ->keyLabel('Exact English service')->valueLabel('Amharic translation')
                        ->addActionLabel('Add service translation')
                        ->helperText('Keys must exactly match the English included services; canonical booking and pricing values do not change.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('tier_level')->badge()->formatStateUsing(fn (string $state): string => strtoupper($state)),
            TextColumn::make('price_etb')->money('ETB')->sortable(),
            TextColumn::make('price_usd')->money('USD')->sortable(),
            IconColumn::make('requires_artist')->boolean(),
            IconColumn::make('is_popular')->boolean(),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSurprisePackages::route('/')];
    }
}
