<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Actions\OrderWorkflowActions;
use App\Filament\Resources\OrderResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            OrderWorkflowActions::updateCosts(),
            OrderWorkflowActions::advanceStage(),
            OrderWorkflowActions::uploadProof(),
            OrderWorkflowActions::cancelOrder(),
        ];
    }
}
