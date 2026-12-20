<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArtistResource\Pages;
use App\Filament\Resources\ArtistResource\RelationManagers\UnavailabilitiesRelationManager;
use App\Models\Artist;
use App\Services\MediaUploader;
use App\Support\Media;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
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
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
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
                TagsInput::make('available_services')->required()->columnSpanFull(),
            ]),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('name_am')->label('Name (Amharic)'),
                    TextInput::make('stage_name_am')->label('Stage name (Amharic)'),
                    Textarea::make('bio_am')->label('Biography (Amharic)')->rows(5)->columnSpanFull(),
                    KeyValue::make('available_services_am')->label('Available services (Amharic)')
                        ->keyLabel('Exact English service')->valueLabel('Amharic translation')
                        ->addActionLabel('Add service translation')
                        ->helperText('Keys must exactly match the English available services. The canonical service is still sent for booking validation.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),
            Section::make('Booking')->columns(2)->schema([
                TextInput::make('participation_fee_etb')->numeric()->minValue(0)->required(),
                TextInput::make('participation_fee_usd')->numeric()->minValue(0)->required(),
                Toggle::make('is_available')->default(true),
                Toggle::make('is_featured')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('avatar_path')->circular()->imageSize(48)
                ->getStateUsing(fn (Artist $record): ?string => Media::url($record->avatar_path)),
            TextColumn::make('name')->searchable()->sortable()->description(fn (Artist $record): ?string => $record->stage_name),
            TextColumn::make('role_type')->badge()->formatStateUsing(fn (string $state): string => ucfirst($state)),
            TextColumn::make('participation_fee_etb')->money('ETB')->sortable(),
            TextColumn::make('participation_fee_usd')->money('USD')->toggleable(),
            IconColumn::make('is_available')->boolean(),
            IconColumn::make('is_featured')->boolean()->toggleable(),
        ])->filters([TernaryFilter::make('is_available'), TernaryFilter::make('is_featured')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [UnavailabilitiesRelationManager::class];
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
