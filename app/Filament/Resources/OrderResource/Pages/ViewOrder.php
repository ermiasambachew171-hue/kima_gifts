<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Actions\OrderQuickActions;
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
            OrderQuickActions::confirmManualPayment(),
            OrderWorkflowActions::advanceStage(),
            OrderQuickActions::assignDelivery(),
            OrderQuickActions::updateArtistBooking(),
            OrderWorkflowActions::updateCosts(),
            OrderWorkflowActions::uploadProof(),
            OrderWorkflowActions::cancelOrder(),
        ];
    }
}
