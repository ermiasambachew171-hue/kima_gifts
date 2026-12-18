<?php

namespace App\Filament\Resources\SurprisePackageResource\Pages;

use App\Filament\Resources\SurprisePackageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSurprisePackages extends ManageRecords
{
    protected static string $resource = SurprisePackageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
