<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Managers see payments of their own deals, only accounting enters them. */
class PaymentPolicy extends OwnedPolicy
{
    public function create(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::Accountant);
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }
}
