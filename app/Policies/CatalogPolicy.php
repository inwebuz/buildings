<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** All staff can look at the catalogue; admins and editors maintain it. */
abstract class CatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff(...StaffRole::cases());
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::Editor);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->isStaff(StaffRole::Admin) && $this->isUnused($record);
    }

    abstract protected function isUnused(Model $record): bool;
}
