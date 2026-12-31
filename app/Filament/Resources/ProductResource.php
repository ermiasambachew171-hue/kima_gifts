<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Tables\Columns\PublicImageColumn;
use App\Models\Product;
use App\Services\MediaUploader;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Product management')
                ->persistTabInQueryString('product-tab')
                ->tabs([
                    Tabs\Tab::make('Gift details')
                        ->icon('heroicon-o-gift')
                        ->schema([
                            Section::make('Basic information')
                                ->description('Identify the gift and choose where it appears in the catalog.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    Select::make('category_id')
                                        ->label('Category')
                                        ->relationship('category', 'name')
                                        ->searchable()->preload()->required()
                                        ->helperText('Customers use this category to filter the gift catalog.'),
                                    TextInput::make('sku')
                                        ->label('SKU / stock code')
                                        ->required()->unique(ignoreRecord: true)->maxLength(255),
                                    TextInput::make('name')
                                        ->label('Gift name')
                                        ->required()->maxLength(255),
                                    TextInput::make('slug')
                                        ->label('URL slug')
                                        ->required()->unique(ignoreRecord: true)->maxLength(255)
                                        ->helperText('Use lowercase letters, numbers, and hyphens, for example: red-rose-gift-box.'),
                                    TagsInput::make('occasions')
                                        ->label('Occasion tags')
                                        ->placeholder('Add an occasion')
                                        ->helperText('Add each occasion as a separate tag. These tags control occasion eligibility.')
                                        ->columnSpanFull(),
                                ])->columnSpanFull(),
                            Section::make('Storefront description')
                                ->description('Write the short summary and full details customers see on the gift page.')
                                ->schema([
                                    Textarea::make('short_description')
                                        ->label('Short description')
                                        ->required()->maxLength(500)->rows(3)
                                        ->columnSpanFull(),
                                    RichEditor::make('description')
                                        ->label('Full description')
                                        ->required()->columnSpanFull(),
                                ])->columnSpanFull(),
                        ]),
                    Tabs\Tab::make('Pricing & inventory')
                        ->icon('heroicon-o-banknotes')
                        ->schema([
                            Section::make('Customer pricing')
                                ->description('Set both currencies. A discount, when provided, is used as the customer-facing price.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    TextInput::make('price_etb')->label('Price (ETB)')->numeric()->minValue(0)->step(0.01)->required(),
                                    TextInput::make('price_usd')->label('Price (USD)')->numeric()->minValue(0)->step(0.01)->required(),
                                    TextInput::make('discount_price_etb')->label('Discount price (ETB)')->numeric()->minValue(0)->step(0.01),
                                    TextInput::make('discount_price_usd')->label('Discount price (USD)')->numeric()->minValue(0)->step(0.01),
                                ])->columnSpanFull(),
                            Section::make('Inventory & profitability')
                                ->description('Procurement costs are for admin reporting; stock is checked again during checkout.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    TextInput::make('procurement_cost_etb')->label('Procurement cost (ETB)')->numeric()->minValue(0)->step(0.01)->default(0)->required(),
                                    TextInput::make('procurement_cost_usd')->label('Procurement cost (USD)')->numeric()->minValue(0)->step(0.01)->default(0)->required(),
                                    TextInput::make('stock_quantity')->label('Available stock')->integer()->minValue(0)->default(0)->required(),
                                    Toggle::make('is_featured')->label('Feature this gift')->default(false),
                                    Toggle::make('is_active')->label('Active in storefront')->default(true)->helperText('Inactive gifts are hidden and cannot be purchased.'),
                                ])->columnSpanFull(),
                        ]),
                    Tabs\Tab::make('Media & translations')
                        ->icon('heroicon-o-photo')
                        ->schema([
                            Section::make('Gallery')
                                ->description('Upload up to six images. The first image is the primary catalog image; drag or use the controls to reorder.')
                                ->schema([
                                    FileUpload::make('gallery')
                                        ->label('Product images')
                                        ->image()->multiple()->reorderable()->maxFiles(6)
                                        ->disk('public')->directory('products')->maxSize(8192)
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                        ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'products'))
                                        ->helperText('JPEG, PNG, or WebP; maximum 8 MB per image.')
                                        ->columnSpanFull(),
                                ])->columnSpanFull(),
                            Section::make('Amharic storefront translation')
                                ->description('Optional customer-facing translation. Blank fields fall back to English; slugs, IDs, options, and prices stay canonical.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    TextInput::make('name_am')->label('Name (Amharic)')->maxLength(255),
                                    Textarea::make('short_description_am')->label('Short description (Amharic)')->maxLength(500)->rows(3)->columnSpanFull(),
                                    Textarea::make('description_am')->label('Full description (Amharic)')->rows(5)->columnSpanFull(),
                                    KeyValue::make('occasions_am')
                                        ->label('Occasion labels (Amharic)')
                                        ->keyLabel('Exact English occasion')->valueLabel('Amharic translation')
                                        ->addActionLabel('Add occasion translation')
                                        ->helperText('Keys must exactly match the English occasion tags.')
                                        ->columnSpanFull(),
                                ])->columnSpanFull()->collapsible(),
                        ]),
                    Tabs\Tab::make('Custom options')
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->schema([
                            Section::make('Product attributes & choices')
                                ->description('Create attributes such as Flower Count or Packaging, then add the choices customers can select. Each choice has its own ETB and USD surcharge. Leave this empty for gifts without custom options.')
                                ->schema([
                                    Repeater::make('attributes')
                                        ->relationship()
                                        ->label('Product attributes')
                                        ->helperText('Use the add button to create an attribute. Expand an attribute to manage its choices.')
                                        ->addActionLabel('Add attribute')
                                        ->itemLabel(fn (array $state): string => (string) ($state['name'] ?? 'New attribute'))
                                        ->defaultItems(0)
                                        ->collapsible()
                                        ->reorderableWithButtons()
                                        ->schema([
                                            TextInput::make('name')
                                                ->label('Attribute name')
                                                ->required()->maxLength(255)
                                                ->placeholder('e.g. Flower Count'),
                                            TextInput::make('name_am')
                                                ->label('Attribute name (Amharic)')
                                                ->maxLength(255)
                                                ->placeholder('Optional translation'),
                                            Toggle::make('is_required')
                                                ->label('Required customer selection')
                                                ->helperText('Require the customer to choose one option from this attribute.')
                                                ->default(false)
                                                ->columnSpanFull(),
                                            Repeater::make('options')
                                                ->relationship()
                                                ->label('Choices for this attribute')
                                                ->helperText('Add a label and any additional price for each choice.')
                                                ->addActionLabel('Add option')
                                                ->itemLabel(fn (array $state): string => (string) ($state['label'] ?? 'New option'))
                                                ->defaultItems(0)
                                                ->collapsible()
                                                ->reorderableWithButtons()
                                                ->schema([
                                                    TextInput::make('label')
                                                        ->label('Option label')
                                                        ->required()->maxLength(255)
                                                        ->placeholder('e.g. 24 Roses'),
                                                    TextInput::make('label_am')
                                                        ->label('Option label (Amharic)')
                                                        ->maxLength(255)
                                                        ->placeholder('Optional translation'),
                                                    TextInput::make('extra_price_etb')
                                                        ->label('Additional price (ETB)')
                                                        ->numeric()->minValue(0)->step(0.01)->default(0)->required(),
                                                    TextInput::make('extra_price_usd')
                                                        ->label('Additional price (USD)')
                                                        ->numeric()->minValue(0)->step(0.01)->default(0)->required(),
                                                ])
                                                ->columns(['default' => 1, 'md' => 2])
                                                ->columnSpanFull(),
                                        ])
                                        ->columns(['default' => 1, 'md' => 2])
                                        ->columnSpanFull(),
                                ])->columnSpanFull(),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            PublicImageColumn::make('gallery')->label('Gift')->square()->imageSize(52)
                ->getStateUsing(fn (Product $record): ?string => $record->gallery[0] ?? null),
            TextColumn::make('name')->searchable()->sortable()->description(fn (Product $record): string => $record->sku),
            TextColumn::make('category.name')->sortable()->toggleable(),
            TextColumn::make('price_etb')->money('ETB')->sortable(),
            TextColumn::make('price_usd')->money('USD')->sortable()->toggleable(),
            TextColumn::make('stock_quantity')->numeric()->sortable()->color(fn (Product $record): string => $record->stock_quantity < 5 ? 'danger' : 'success'),
            IconColumn::make('is_featured')->boolean()->toggleable(),
            IconColumn::make('is_active')->boolean(),
        ])->filters([
            SelectFilter::make('category')->relationship('category', 'name'),
            TernaryFilter::make('is_featured'), TernaryFilter::make('is_active'), TrashedFilter::make(),
        ])->recordActions([
            EditAction::make(), DeleteAction::make(), RestoreAction::make(), ForceDeleteAction::make(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
