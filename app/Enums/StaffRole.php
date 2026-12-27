<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StaffRole: string implements HasLabel
{
    case Admin = 'admin';
    case SalesHead = 'sales_head';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Editor = 'editor';

    public function getLabel(): string
    {
        return __('catalog.role.'.$this->value);
    }
}
