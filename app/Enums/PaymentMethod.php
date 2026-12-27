<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Bank = 'bank';
    case Card = 'card';
    case Cash = 'cash';

    public function getLabel(): string
    {
        return __('sales.payment_method.'.$this->value);
    }
}
