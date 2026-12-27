<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Units appear and disappear with the block generator, prices belong to sales. */
class UnitPolicy extends CatalogPolicy
{
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead);
    }

    protected function isUnused(Model $record): bool
    {
        return false;
    }
}
