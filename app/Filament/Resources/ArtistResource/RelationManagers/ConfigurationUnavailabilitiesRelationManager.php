<?php

namespace App\Filament\Resources\ArtistResource\RelationManagers;

use App\Models\ArtistConfigurationUnavailability;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ConfigurationUnavailabilitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'configurationUnavailabilities';

    protected static ?string $title = 'Exact configuration unavailable dates';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('unavailable_date')->required()->native(false)->minDate(now()->startOfDay())
                ->helperText('Rule identity is artist, date, gift bundle, service tier, and artist service. Gift items and options are quote-validated but are not availability-key identity.')
                ->rules(fn (Get $get): array => [$this->configurationRule($get)]),
            Select::make('surprise_package_id')->label('Gift bundle')
                ->relationship('package', 'name', fn (Builder $query): Builder => $query->active()->giftBundles())
                ->searchable()->preload()->required()
                ->rules(fn (Get $get): array => [$this->configurationRule($get)]),
            Select::make('service_package_id')->label('Service tier')
                ->relationship('servicePackage', 'name', fn (Builder $query): Builder => $query->active()->serviceTiers()->whereIn('tier_level', ['vip', 'vvip']))
                ->searchable()->preload()->required()
                ->rules(fn (Get $get): array => [$this->configurationRule($get)]),
            Select::make('artist_service_id')->label('Artist service')
                ->relationship('artistService', 'name', fn (Builder $query): Builder => $query->active()->whereHas(
                    'offers',
                    fn (Builder $offer): Builder => $offer->where('artist_id', $this->getOwnerRecord()->id)->where('is_active', true),
                ))
                ->searchable()->preload()->required()
                ->rules(fn (Get $get): array => [$this->configurationRule($get)])
                ->helperText('Only active services offered by this artist are accepted.'),
            TextInput::make('reason')->maxLength(255)->columnSpanFull(),
        ])->columns(2);
    }

    private function configurationRule(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            $record = $this->getMountedTableActionRecord();
            try {
                ArtistConfigurationUnavailability::validateConfigurationData([
                    'unavailable_date' => $get('unavailable_date'),
                    'surprise_package_id' => $get('surprise_package_id'),
                    'service_package_id' => $get('service_package_id'),
                    'artist_service_id' => $get('artist_service_id'),
                ], (int) $this->getOwnerRecord()->id, $record instanceof ArtistConfigurationUnavailability ? $record->getKey() : null);
            } catch (ValidationException $exception) {
                $field = str($attribute)->afterLast('.')->toString();
                $message = $exception->validator->errors()->first($field);
                if ($message !== '') {
                    $fail($message);
                }
            }
        };
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('unavailable_date')->columns([
            TextColumn::make('unavailable_date')->date('M d, Y')->sortable(),
            TextColumn::make('package.name')->label('Gift bundle')->searchable()->wrap(),
            TextColumn::make('servicePackage.name')->label('Service tier')->searchable()->wrap(),
            TextColumn::make('artistService.name')->label('Artist service')->searchable()->wrap(),
            TextColumn::make('reason')->searchable()->wrap(),
        ])->headerActions([CreateAction::make()])->recordActions([
            EditAction::make(), DeleteAction::make(),
        ]);
    }
}
