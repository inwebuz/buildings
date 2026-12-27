<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UnitStatus: string implements HasColor, HasLabel
{
    case Free = 'free';
    case Reserved = 'reserved';
    case Processing = 'processing';
    case Sold = 'sold';
    case Unavailable = 'unavailable';

    public function getLabel(): string
    {
        return __('catalog.status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Free => 'success',
            self::Reserved => 'warning',
            self::Processing => 'info',
            self::Sold => 'danger',
            self::Unavailable => 'gray',
        };
    }

    /** Buyers do not need to know whether a reserved unit already has paperwork. */
    public function forPublic(): self
    {
        return $this === self::Processing ? self::Reserved : $this;
    }
}
