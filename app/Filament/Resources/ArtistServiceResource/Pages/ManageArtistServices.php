<?php

namespace App\Filament\Resources\ArtistServiceResource\Pages;

use App\Filament\Resources\ArtistServiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArtistServices extends ManageRecords
{
    protected static string $resource = ArtistServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
