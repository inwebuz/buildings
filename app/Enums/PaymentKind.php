<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentKind: string implements HasLabel
{
    case Payment = 'payment';
    case Refund = 'refund';
    case Reversal = 'reversal';

    public function getLabel(): string
    {
        return __('sales.payment_kind.'.$this->value);
    }
}
