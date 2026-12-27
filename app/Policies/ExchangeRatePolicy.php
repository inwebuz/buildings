<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ExchangeRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager, StaffRole::Accountant);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::Accountant);
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
