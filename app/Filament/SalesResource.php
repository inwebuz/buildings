<?php

namespace App\Filament;

use App\Enums\StaffRole;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

/** Lists only what the signed-in employee may see. */
abstract class SalesResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\UnitEnum|null $navigationGroup = 'Продажи';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    public static function isHead(): bool
    {
        return auth()->user()?->isStaff(StaffRole::Admin, StaffRole::SalesHead) ?? false;
    }

    /** Only heads choose a manager; everyone else works for themselves. */
    protected static function managerField(string $name, string $label): Select
    {
        return Select::make($name)->label($label)->searchable()->preload()->required()
            ->options(fn (): array => User::query()->role([StaffRole::Admin->value, StaffRole::SalesHead->value, StaffRole::Manager->value])->orderBy('name')->pluck('name', 'id')->all())
            ->default(fn (): ?int => auth()->id())
            ->visible(fn (): bool => self::isHead());
    }
}
