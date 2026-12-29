<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SurprisePackageResource\Pages;
use App\Models\SurprisePackage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use UnitEnum;

class SurprisePackageResource extends Resource
{
    protected static ?string $model = SurprisePackage::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';
    protected static string|UnitEnum|null $navigationGroup = 'Catalog';
    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $artistTier = fn (Get $get): bool => $get('package_type') === 'service_tier'
            && in_array($get('tier_level'), ['vip', 'vvip'], true);

        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            Select::make('package_type')->options([
                'gift_bundle' => 'Preconfigured gift bundle',
                'service_tier' => 'Global surprise service tier',
            ])->default('gift_bundle')->required()->live()
                ->disabled(fn (?SurprisePackage $record): bool => $record !== null)
                ->dehydrated(fn (?SurprisePackage $record): bool => $record === null)
                ->helperText('Bundles contain exact locked gifts and belong to occasions. Service tiers are reusable on every occasion and contain no gifts. Type is fixed after creation to prevent stale tiers, items, or assignments.'),
            Select::make('tier_level')->options(['standard' => 'Standard', 'vip' => 'VIP', 'vvip' => 'VVIP'])
                ->visible(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->required(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->dehydrated(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->unique(ignoreRecord: true)
                ->helperText('Standard never takes an artist. VIP and VVIP always require an assigned occasion artist.'),
            Select::make('default_artist_service_id')->label('Default artist service')
                ->relationship('defaultArtistService', 'name', fn (Builder $query): Builder => $query->active()->orderBy('sort_order')->orderBy('name'))
                ->searchable()->preload()->visible($artistTier)->required($artistTier)->dehydrated($artistTier)
                ->rule(
                    Rule::exists('artist_services', 'id')->where(fn ($query) => $query->where('is_active', true)),
                    $artistTier,
                )
                ->helperText('Used when the customer has not chosen another service. The selected artist must offer this service; otherwise the customer must choose one of that artist’s active offers.'),
            Select::make('occasions')->relationship('occasions', 'name', fn (Builder $query): Builder => $query->active())
                ->multiple()->searchable()->preload()->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('package_type') === 'gift_bundle')
                ->dehydrated(fn (Get $get): bool => $get('package_type') === 'gift_bundle')
                ->helperText('Assign this independent bundle to one or more occasions. Contents never inherit or accumulate from another bundle.'),
            TextInput::make('tagline')->required()->columnSpanFull(),
            Textarea::make('description')->required()->rows(4)->columnSpanFull(),
            TextInput::make('price_etb')->numeric()->minValue(0)->required(),
            TextInput::make('price_usd')->numeric()->minValue(0)->required(),
            Section::make('Delivery and equipment')
                ->description('Set this package’s own vehicle, delivery, and equipment fee. Checkout selects one gift bundle and one service tier, shows both lines, and adds them together. Existing orders keep their saved fee snapshots.')
                ->schema([
                    TextInput::make('delivery_fee_etb')->label('Delivery / equipment (ETB)')->numeric()->minValue(0)->required()
                        ->default(fn (Get $get): float => $get('package_type') === 'service_tier' ? 0.0 : (float) config('kima.delivery_fee.ETB', 100)),
                    TextInput::make('delivery_fee_usd')->label('Delivery / equipment (USD)')->numeric()->minValue(0)->required()
                        ->default(fn (Get $get): float => $get('package_type') === 'service_tier' ? 0.0 : (float) config('kima.delivery_fee.USD', 2)),
                ])->columns(2)->columnSpanFull(),
            TagsInput::make('occasion_services')->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->required(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->dehydrated(fn (Get $get): bool => $get('package_type') === 'service_tier')
                ->helperText('Included in the tier fee. Letter, packaging, photo, and capture services listed here have no separate charge.'),
            Toggle::make('is_popular')->default(false),
            Toggle::make('is_active')->default(true),
            Section::make('Exact preselected gift items')
                ->description('Customers see these gifts, quantities, and options as locked and read-only. They cannot be removed, changed, or added again as extras. Gift prices and stock still come from each product.')
                ->visible(fn (Get $get): bool => $get('package_type') === 'gift_bundle')
                ->schema([
                    Repeater::make('items')->relationship()->collapsible()->addActionLabel('Add bundle gift')
                        ->minItems(1)->required()
                        ->schema([
                            Select::make('product_id')->label('Gift')
                                ->relationship('product', 'name', fn (Builder $query): Builder => $query->active())
                                ->searchable()->preload()->required()->distinct()->columnSpan(2),
                            TextInput::make('quantity')->integer()->minValue(1)->maxValue(50)->default(1)->required(),
                            KeyValue::make('selected_options')->label('Preset option IDs')
                                ->keyLabel('Attribute ID')->valueLabel('Option ID')
                                ->helperText('Canonical attribute ID => option ID pairs. Blank required options use the first available option; invalid IDs are rejected at quote time.')
                                ->columnSpanFull(),
                        ])->columns(3)->columnSpanFull(),
                ]),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    TextInput::make('tagline_am')->label('Tagline (Amharic)')->columnSpanFull(),
                    Textarea::make('description_am')->label('Description (Amharic)')->rows(4)->columnSpanFull(),
                    KeyValue::make('occasion_services_am')->label('Included tier services (Amharic)')
                        ->keyLabel('Exact English service')->valueLabel('Amharic translation')
                        ->addActionLabel('Add service translation')
                        ->visible(fn (Get $get): bool => $get('package_type') === 'service_tier')
                        ->dehydrated(fn (Get $get): bool => $get('package_type') === 'service_tier')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('package_type')->badge()->formatStateUsing(fn (string $state): string => (string) str($state)->headline()),
            TextColumn::make('tier_level')->badge()->formatStateUsing(fn (?string $state): string => $state ? strtoupper($state) : 'Independent'),
            TextColumn::make('price_etb')->money('ETB')->sortable(),
            TextColumn::make('price_usd')->money('USD')->sortable(),
            TextColumn::make('delivery_fee_etb')->label('Delivery ETB')->money('ETB')->sortable()->toggleable(),
            TextColumn::make('delivery_fee_usd')->label('Delivery USD')->money('USD')->sortable()->toggleable(),
            TextColumn::make('defaultArtistService.name')->label('Default artist service')->toggleable(),
            TextColumn::make('items_count')->counts('items')->label('Preset gifts')->sortable(),
            TextColumn::make('artist_requirement')->label('Artist')->badge()
                ->state(fn (SurprisePackage $record): string => $record->requiresArtist() ? 'Required' : 'Not required')
                ->color(fn (SurprisePackage $record): string => $record->requiresArtist() ? 'warning' : 'success'),
            IconColumn::make('is_popular')->boolean(),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSurprisePackages::route('/')];
    }
}
