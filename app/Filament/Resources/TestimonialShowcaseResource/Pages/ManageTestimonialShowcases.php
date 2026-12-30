<?php

namespace App\Filament\Resources\TestimonialShowcaseResource\Pages;

use App\Filament\Resources\TestimonialShowcaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTestimonialShowcases extends ManageRecords
{
    protected static string $resource = TestimonialShowcaseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
