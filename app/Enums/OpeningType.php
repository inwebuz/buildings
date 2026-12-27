<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Everything that makes a gap in a wall. */
enum OpeningType: string implements HasLabel
{
    case Window = 'window';
    case Balcony = 'balcony';
    case Door = 'door';
    case Passage = 'passage';
    case Entrance = 'entrance';

    public function getLabel(): string
    {
        return match ($this) {
            self::Window => 'Окно',
            self::Balcony => 'Балкон',
            self::Door => 'Дверь',
            self::Passage => 'Проём без двери',
            self::Entrance => 'Входная дверь',
        };
    }

    public function isFacade(): bool
    {
        return $this === self::Window || $this === self::Balcony;
    }
}
