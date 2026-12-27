<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Currency: string implements HasLabel
{
    case UZS = 'UZS';
    case USD = 'USD';

    public const MINOR_UNITS = 100;

    public function getLabel(): string
    {
        return __('catalog.currency.'.$this->value);
    }

    public function format(int $minor): string
    {
        $decimals = $minor % self::MINOR_UNITS === 0 ? 0 : 2;
        $amount = number_format($minor / self::MINOR_UNITS, $decimals, ',', "\u{00A0}");

        return $this === self::USD ? '$'.$amount : $amount."\u{00A0}".$this->getLabel();
    }

    /** @param  int  $rate  tiyins for one dollar */
    public function convert(int $minor, self $to, int $rate): int
    {
        return match (true) {
            $this === $to => $minor,
            $to === self::UZS => intdiv($minor * $rate + intdiv(self::MINOR_UNITS, 2), self::MINOR_UNITS),
            default => intdiv($minor * self::MINOR_UNITS + intdiv($rate, 2), $rate),
        };
    }

    /** Reads what a person typed: "1 234 567,5" becomes 123456750. */
    public static function parse(string $value): ?int
    {
        $value = str_replace(',', '.', preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value));
        if (! preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $value, $match)) {
            return null;
        }

        return (int) $match[1] * self::MINOR_UNITS + (int) str_pad($match[2] ?? '', 2, '0');
    }

    /** Compact form for the sales grid: "515,2 млн", "$45,3 тыс." */
    public function short(int $minor): string
    {
        $value = $minor / self::MINOR_UNITS;
        [$divisor, $suffix] = $value >= 1_000_000 ? [1_000_000, ' млн'] : [1_000, ' тыс.'];

        return ($this === self::USD ? '$' : '').rtrim(rtrim(number_format($value / $divisor, 1, ',', ''), '0'), ',').$suffix;
    }
}
