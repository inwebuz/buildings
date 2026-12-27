<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LeadStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Converted = 'converted';
    case Lost = 'lost';

    public function getLabel(): string
    {
        return __('sales.lead_status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::InProgress => 'info',
            self::Converted => 'success',
            self::Lost => 'gray',
        };
    }
}
