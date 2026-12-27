<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnitType: string implements HasLabel
{
    case Apartment = 'apartment';
    case Office = 'office';
    case Shop = 'shop';
    case Parking = 'parking';
    case Storage = 'storage';

    public function getLabel(): string
    {
        return __('catalog.type.'.$this->value);
    }
}
