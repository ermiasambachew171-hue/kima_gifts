<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TestimonialShowcaseResource\Pages;
use App\Models\TestimonialShowcase;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class TestimonialShowcaseResource extends Resource
{
    protected static ?string $model = TestimonialShowcase::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|UnitEnum|null $navigationGroup = 'Experiences';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('order_id')->relationship('order', 'order_number')->searchable()->preload(),
            TextInput::make('title')->required()->columnSpanFull(),
            TextInput::make('customer_name')->required(),
            TextInput::make('customer_location')->required(),
            TextInput::make('recipient_city')->required(),
            Select::make('surprise_tier')->options(['standard' => 'Standard', 'vip' => 'VIP', 'vvip' => 'VVIP'])->required(),
            Select::make('artist_id')->relationship('artist', 'name')->searchable()->preload(),
            Select::make('rating')->options([1 => '1 star', 2 => '2 stars', 3 => '3 stars', 4 => '4 stars', 5 => '5 stars'])->required()->default(5),
            Textarea::make('quote')->required()->rows(4)->columnSpanFull(),
            Section::make('Amharic storefront translation')->description('Optional customer-facing translation. Blank fields fall back to English.')
                ->schema([
                    TextInput::make('title_am')->label('Title (Amharic)')->columnSpanFull(),
                    TextInput::make('customer_name_am')->label('Customer name (Amharic)'),
                    TextInput::make('customer_location_am')->label('Customer location (Amharic)'),
                    TextInput::make('recipient_city_am')->label('Recipient city (Amharic)'),
                    Textarea::make('quote_am')->label('Quote (Amharic)')->rows(4)->columnSpanFull(),
                ])->columns(2)->collapsible(),
            Select::make('media_type')->options(['photo' => 'Photo', 'video' => 'Video'])->required()->live()->default('photo'),
            FileUpload::make('media_path')->required()->disk('public')->directory('showcase')->maxSize(81920)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime'])
                ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'showcase'))
                ->columnSpanFull(),
            TextInput::make('video_url')->url()->visible(fn (Get $get): bool => $get('media_type') === 'video'),
            Toggle::make('is_featured')->default(false),
            Toggle::make('is_approved')->default(false)->helperText('Only approved moments appear on the public storefront.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('media_path')->square()->imageSize(52)
                ->getStateUsing(fn (TestimonialShowcase $record): ?string => $record->media_type === 'photo' ? Media::url($record->media_path) : null)
                ->defaultImageUrl(asset('images/ethiopian-artist.jpg')),
            TextColumn::make('title')->searchable()->sortable()->description(fn (TestimonialShowcase $record): string => $record->customer_name),
            TextColumn::make('surprise_tier')->badge()->formatStateUsing(fn ($state): string => strtoupper(is_object($state) ? $state->value : $state)),
            TextColumn::make('artist.name')->toggleable(),
            TextColumn::make('rating')->suffix(' ★')->sortable(),
            IconColumn::make('is_featured')->boolean(),
            IconColumn::make('is_approved')->boolean(),
        ])->filters([
            SelectFilter::make('surprise_tier')->options(['standard' => 'Standard', 'vip' => 'VIP', 'vvip' => 'VVIP']),
            TernaryFilter::make('is_featured'), TernaryFilter::make('is_approved'),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageTestimonialShowcases::route('/')];
    }
}
