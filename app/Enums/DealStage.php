<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DealStage: string implements HasColor, HasLabel
{
    case Reserved = 'reserved';
    case Processing = 'processing';
    case Won = 'won';
    case Lost = 'lost';

    public function getLabel(): string
    {
        return __('sales.stage.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Reserved => 'warning',
            self::Processing => 'info',
            self::Won => 'success',
            self::Lost => 'gray',
        };
    }
}
