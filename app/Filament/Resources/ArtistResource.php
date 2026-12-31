<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArtistResource\Pages;
use App\Filament\Resources\ArtistResource\RelationManagers\ConfigurationUnavailabilitiesRelationManager;
use App\Filament\Resources\ArtistResource\RelationManagers\UnavailabilitiesRelationManager;
use App\Models\Artist;
use App\Services\MediaUploader;
use App\Filament\Tables\Columns\PublicImageColumn;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class ArtistResource extends Resource
{
    protected static ?string $model = Artist::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-microphone';

    protected static string|UnitEnum|null $navigationGroup = 'Experiences';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Artist profile')->columns(2)->schema([
                TextInput::make('name')->required(),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                TextInput::make('stage_name'),
                Select::make('role_type')->options(['musician' => 'Musician', 'actor' => 'Actor', 'comedian' => 'Comedian', 'influencer' => 'Influencer'])->required(),
                Textarea::make('bio')->required()->rows(5)->columnSpanFull(),
                FileUpload::make('avatar_path')->image()->disk('public')->directory('artists')->maxSize(8192)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'artists')),
                TextInput::make('preview_video_url')->url()->maxLength(255),
            ]),
            Section::make('Individually priced services')
                ->description('Choose reusable services from Artist Services, then set this artist’s own ETB and USD price for each. Live performances, greetings, handovers, and appearances can therefore have different prices. The former shared participation fee is not used for new quotes.')
                ->schema([
                    Repeater::make('serviceOffers')->relationship()->collapsible()->addActionLabel('Add priced service')
                        ->minItems(1)->required()->columns(2)->columnSpanFull()
                        ->schema([
                            Select::make('artist_service_id')->label('Service')
                                ->relationship('service', 'name', fn (Builder $query): Builder => $query->active()->orderBy('sort_order')->orderBy('name'))
                                ->searchable()->preload()->required()->distinct()->columnSpanFull(),
                            TextInput::make('price_etb')->label('Price (ETB)')->numeric()->minValue(0)->default(0)->required(),
                            TextInput::make('price_usd')->label('Price (USD)')->numeric()->minValue(0)->default(0)->required(),
                            TextInput::make('sort_order')->integer()->minValue(0)->default(0)->required(),
                            Toggle::make('is_active')->label('Offered for new bookings')->default(true)->required(),
                        ]),
                ]),
            Section::make('Amharic storefront translation')->description('Optional artist-profile translation. Service-name translations are managed once in Artist Services. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    TextInput::make('stage_name_am')->label('Stage name (Amharic)'),
                    Textarea::make('bio_am')->label('Biography (Amharic)')->rows(5)->columnSpanFull(),
                ])->columns(2)->collapsible(),
            Section::make('Booking')->columns(2)->schema([
                Toggle::make('is_available')->default(true),
                Toggle::make('is_featured')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            PublicImageColumn::make('avatar_path')->circular()->imageSize(48),
            TextColumn::make('name')->searchable()->sortable()->description(fn (Artist $record): ?string => $record->stage_name),
            TextColumn::make('role_type')->badge()->formatStateUsing(fn (string $state): string => ucfirst($state)),
            TextColumn::make('service_offers_count')->counts('serviceOffers')->label('Priced services')->sortable(),
            IconColumn::make('is_available')->boolean(),
            IconColumn::make('is_featured')->boolean()->toggleable(),
        ])->filters([TernaryFilter::make('is_available'), TernaryFilter::make('is_featured')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [UnavailabilitiesRelationManager::class, ConfigurationUnavailabilitiesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListArtists::route('/'),
            'create' => Pages\CreateArtist::route('/create'),
            'edit' => Pages\EditArtist::route('/{record}/edit'),
        ];
    }
}
