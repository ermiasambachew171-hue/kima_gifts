<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class HistoriesRelationManager extends RelationManager
{
    protected static string $relationship = 'histories';
    protected static ?string $title = 'Status history';

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('status')->badge()->formatStateUsing(fn ($state): string => OrderResource::statusLabel($state))
                ->color(fn ($state): string => OrderResource::statusColor($state)),
            TextColumn::make('public_note')->wrap()->toggleable(),
            TextColumn::make('internal_note')->wrap()->toggleable(),
            TextColumn::make('changedBy.name')->label('Changed by')->placeholder('System'),
            TextColumn::make('created_at')->dateTime('M d, Y · H:i')->sortable(),
        ])->defaultSort('created_at', 'desc')->paginated(false);
    }
}
