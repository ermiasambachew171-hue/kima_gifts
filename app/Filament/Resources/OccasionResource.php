<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OccasionResource\Pages;
use App\Models\Occasion;
use App\Services\MediaUploader;
use App\Support\Media;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class OccasionResource extends Resource
{
    protected static ?string $model = Occasion::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Occasion page')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('name_am')->label('Name (Amharic)')->maxLength(255),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->maxLength(255),
                Textarea::make('description')->required()->rows(4)->columnSpanFull(),
                Textarea::make('description_am')->label('Description (Amharic)')->rows(4)->columnSpanFull()
                    ->helperText('Optional. Blank Amharic content falls back to English on the storefront.'),
                FileUpload::make('image_path')->image()->disk('public')->directory('occasions')
                    ->maxSize(8192)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'occasions'))
                    ->helperText('Used as the occasion/holiday poster and as the video poster.'),
                FileUpload::make('video_path')->label('Header video (optional)')->disk('public')->directory('occasions')
                    ->maxSize(81920)->acceptedFileTypes(['video/mp4', 'video/quicktime'])
                    ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'occasions'))
                    ->helperText('MP4 or MOV, up to 80 MB. Featured occasions with video can be highlighted in the homepage hero.'),
                TextInput::make('video_url')->label('External header video URL (optional)')->url()->maxLength(255)
                    ->helperText('Used when no uploaded video is present. Prefer a direct MP4/WebM URL.'),
                TextInput::make('sort_order')->integer()->default(0)->required(),
                Toggle::make('is_featured')->default(false)->helperText('Featured active occasions appear on the homepage.'),
                Toggle::make('is_active')->default(true)->helperText('Inactive occasion pages return not found.'),
            ]),
            Section::make('Curated catalog')->description('Choose the gifts, independent bundles, and artists available on this occasion page. Prices, stock, membership, and availability are rechecked by the server.')->schema([
                Select::make('products')->relationship('products', 'name', fn (Builder $query): Builder => $query->active())
                    ->multiple()->searchable()->preload()->helperText('Active gifts eligible as optional extras, except products locked in the selected bundle.'),
                Select::make('packages')->relationship('packages', 'name', fn (Builder $query): Builder => $query->active()->giftBundles())
                    ->multiple()->searchable()->preload()->helperText('Assign multiple independent gift bundles. Each keeps its own complete gift list and fee; global service tiers need no occasion assignment.'),
                Select::make('artists')->relationship('artists', 'name')
                    ->multiple()->searchable()->preload()->helperText('Only these artists can fulfill VIP/VVIP orders for this occasion. Standard never takes an artist.'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('image_path')->label('Image')->square()->imageSize(48)
                ->getStateUsing(fn (Occasion $record): ?string => Media::url($record->image_path)),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('slug')->searchable()->toggleable(),
            TextColumn::make('products_count')->counts('products')->label('Gifts')->sortable(),
            TextColumn::make('packages_count')->counts('packages')->label('Gift bundles')->sortable(),
            TextColumn::make('artists_count')->counts('artists')->label('Artists')->sortable()->toggleable(),
            TextColumn::make('sort_order')->sortable(),
            IconColumn::make('is_featured')->boolean(),
            IconColumn::make('is_active')->boolean(),
        ])->filters([
            TernaryFilter::make('is_featured'),
            TernaryFilter::make('is_active'),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOccasions::route('/')];
    }
}
