<?php

namespace App\Filament\Resources\ArtistResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UnavailabilitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'unavailabilities';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('unavailable_date')->required()->native(false),
            TextInput::make('reason')->maxLength(255),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('unavailable_date')->columns([
            TextColumn::make('unavailable_date')->date('M d, Y')->sortable(),
            TextColumn::make('reason')->searchable()->wrap(),
        ])->headerActions([CreateAction::make()])->recordActions([
            EditAction::make(), DeleteAction::make(),
        ]);
    }
}
