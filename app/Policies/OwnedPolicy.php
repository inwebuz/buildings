<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Sales records: managers handle their own, accountants only read. */
abstract class OwnedPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager, StaffRole::Accountant);
    }

    public function view(User $user, Model $record): bool
    {
        return $record->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->create($user) && $record->isVisibleTo($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
