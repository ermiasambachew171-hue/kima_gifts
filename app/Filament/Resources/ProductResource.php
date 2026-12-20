<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Models\Product;
use App\Services\MediaUploader;
use App\Support\Media;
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
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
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
            Section::make('Gift details')->columns(2)->schema([
                Select::make('category_id')->relationship('category', 'name')->searchable()->preload()->required(),
                TextInput::make('sku')->required()->unique(ignoreRecord: true),
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                Textarea::make('short_description')->required()->maxLength(500)->rows(3)->columnSpanFull(),
                RichEditor::make('description')->required()->columnSpanFull(),
                TagsInput::make('occasions')->placeholder('Add an occasion')->columnSpanFull(),
            ]),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English; slugs, IDs, options, and prices stay canonical.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)')->maxLength(255),
                    Textarea::make('short_description_am')->label('Short description (Amharic)')->maxLength(500)->rows(3)->columnSpanFull(),
                    Textarea::make('description_am')->label('Full description (Amharic)')->rows(5)->columnSpanFull(),
                    KeyValue::make('occasions_am')->label('Occasion labels (Amharic)')
                        ->keyLabel('Exact English occasion')->valueLabel('Amharic translation')
                        ->addActionLabel('Add occasion translation')
                        ->helperText('Keys must exactly match the English occasion tags.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),
            Section::make('Pricing, inventory & profitability')->columns(2)->schema([
                TextInput::make('price_etb')->numeric()->minValue(0)->required(),
                TextInput::make('price_usd')->numeric()->minValue(0)->required(),
                TextInput::make('discount_price_etb')->numeric()->minValue(0),
                TextInput::make('discount_price_usd')->numeric()->minValue(0),
                TextInput::make('procurement_cost_etb')->numeric()->minValue(0)->default(0)->required(),
                TextInput::make('procurement_cost_usd')->numeric()->minValue(0)->default(0)->required(),
                TextInput::make('stock_quantity')->integer()->minValue(0)->default(0)->required(),
                Toggle::make('is_featured')->default(false),
                Toggle::make('is_active')->default(true),
            ]),
            Section::make('Gallery')->schema([
                FileUpload::make('gallery')->image()->multiple()->reorderable()->maxFiles(6)
                    ->disk('public')->directory('products')->maxSize(8192)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'products'))
                    ->columnSpanFull(),
            ]),
            Section::make('Custom options')->schema([
                Repeater::make('attributes')->relationship()->collapsible()->schema([
                    TextInput::make('name')->required(),
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    Toggle::make('is_required')->default(false),
                    Repeater::make('options')->relationship()->collapsible()->schema([
                        TextInput::make('label')->required(),
                        TextInput::make('label_am')->label('Label (Amharic)'),
                        TextInput::make('extra_price_etb')->numeric()->minValue(0)->default(0)->required(),
                        TextInput::make('extra_price_usd')->numeric()->minValue(0)->default(0)->required(),
                    ])->columns(2),
                ])->columns(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('gallery')->label('Gift')->square()->imageSize(52)
                ->getStateUsing(fn (Product $record): ?string => Media::url($record->gallery[0] ?? null)),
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
