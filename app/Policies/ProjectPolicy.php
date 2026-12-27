<?php

namespace App\Policies;

use Illuminate\Database\Eloquent\Model;

class ProjectPolicy extends CatalogPolicy
{
    protected function isUnused(Model $record): bool
    {
        return ! $record->blocks()->exists() && ! $record->floorPlans()->exists();
    }
}
