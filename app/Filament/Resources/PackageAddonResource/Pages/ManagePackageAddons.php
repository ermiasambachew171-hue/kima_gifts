<?php

namespace App\Filament\Resources\PackageAddonResource\Pages;

use App\Filament\Resources\PackageAddonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePackageAddons extends ManageRecords
{
    protected static string $resource = PackageAddonResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
