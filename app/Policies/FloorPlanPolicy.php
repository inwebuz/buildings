<?php

namespace App\Policies;

use Illuminate\Database\Eloquent\Model;

class FloorPlanPolicy extends CatalogPolicy
{
    protected function isUnused(Model $record): bool
    {
        return ! $record->floors()->exists();
    }
}
