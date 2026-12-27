<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\FloorPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFloorPlans extends ManageRecords
{
    protected static string $resource = FloorPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
