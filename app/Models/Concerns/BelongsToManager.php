<?php

namespace App\Models\Concerns;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Managers work with their own records; heads and accountants see everything. */
trait BelongsToManager
{
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, $this->managerColumn());
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Accountant)) {
            return;
        }
        if (! $user->isStaff(StaffRole::Manager)) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(function (Builder $query) use ($user): void {
            $query->where($this->managerColumn(), $user->getKey());
            if ($this->unassignedIsVisible()) {
                $query->orWhereNull($this->managerColumn());
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }

    protected function managerColumn(): string
    {
        return 'manager_id';
    }

    protected function unassignedIsVisible(): bool
    {
        return false;
    }
}
