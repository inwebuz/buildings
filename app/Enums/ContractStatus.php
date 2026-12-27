<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ContractStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Signed = 'signed';
    /** A draft that was never signed. */
    case Annulled = 'annulled';
    /** A signed contract that was cancelled. */
    case Terminated = 'terminated';

    public function getLabel(): string
    {
        return __('sales.contract_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Signed => 'success',
            self::Annulled => 'gray',
            self::Terminated => 'danger',
        };
    }
}
