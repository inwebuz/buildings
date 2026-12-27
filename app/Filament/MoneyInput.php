<?php

namespace App\Filament;

use App\Enums\Currency;
use Closure;
use Filament\Forms\Components\TextInput;

/** A sum typed as "1 234 567,50". The form state stays text; services get minor units from Currency::parse(). */
class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)->maxLength(30)->extraInputAttributes(['inputmode' => 'decimal'])->autocomplete(false)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (Currency::parse((string) $value) === null) {
                    $fail('Введите сумму, например 1 500 000 или 1500,50.');
                }
            });
    }

    /** The reverse of Currency::parse(). */
    public static function text(int $minor): string
    {
        return number_format($minor / Currency::MINOR_UNITS, $minor % Currency::MINOR_UNITS === 0 ? 0 : 2, ',', ' ');
    }
}
