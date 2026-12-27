<?php

namespace App\Filament\Resources\Pages;

use App\Enums\LeadStatus;
use App\Filament\Resources\LeadResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeads extends ManageRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => ['manager_id' => auth()->id(), 'status' => LeadStatus::InProgress] + $data)];
    }
}
