<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RoomKind: string implements HasLabel
{
    case Living = 'living';
    case Bedroom = 'bedroom';
    case Kids = 'kids';
    case Kitchen = 'kitchen';
    case KitchenLiving = 'kitchen_living';
    case Bath = 'bath';
    case Toilet = 'toilet';
    case Hall = 'hall';
    case Storage = 'storage';
    case Loggia = 'loggia';
    case Other = 'other';

    public function getLabel(): string
    {
        return __('catalog.room.'.$this->value);
    }
}
