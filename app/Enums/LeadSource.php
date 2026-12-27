<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LeadSource: string implements HasLabel
{
    case Site = 'site';
    case Call = 'call';
    case Office = 'office';
    case Social = 'social';
    case Referral = 'referral';

    public function getLabel(): string
    {
        return __('sales.source.'.$this->value);
    }
}
