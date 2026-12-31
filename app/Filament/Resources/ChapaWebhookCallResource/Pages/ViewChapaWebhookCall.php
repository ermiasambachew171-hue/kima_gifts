<?php

namespace App\Filament\Resources\ChapaWebhookCallResource\Pages;

use App\Filament\Resources\ChapaWebhookCallResource;
use Filament\Resources\Pages\ViewRecord;

class ViewChapaWebhookCall extends ViewRecord
{
    protected static string $resource = ChapaWebhookCallResource::class;

    protected function getHeaderActions(): array
    {
        return [ChapaWebhookCallResource::reverifyAction()];
    }
}
