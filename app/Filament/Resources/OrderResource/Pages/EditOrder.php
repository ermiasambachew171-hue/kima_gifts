<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Actions\OrderQuickActions;
use App\Filament\Actions\OrderWorkflowActions;
use App\Filament\Resources\OrderResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            OrderQuickActions::confirmManualPayment(),
            OrderWorkflowActions::advanceStage(),
            OrderQuickActions::assignDelivery(),
            OrderQuickActions::updateArtistBooking(),
            OrderWorkflowActions::uploadProof(),
            OrderWorkflowActions::cancelOrder(),
        ];
    }
}
