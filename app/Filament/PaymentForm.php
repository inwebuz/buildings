<?php

namespace App\Filament;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\Contract;
use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

class PaymentForm
{
    public static function fields(Contract $contract, ?int $suggested): array
    {
        $codes = array_unique([$contract->currency->value, ...config('sales.payment_currencies')]);

        return [Grid::make(2)->schema([
            MoneyInput::make('amount')->label('Сумма')->required()->default($suggested ? MoneyInput::text($suggested) : null),
            Select::make('currency')->label('Валюта')->required()->selectablePlaceholder(false)->live()
                ->options(collect($codes)->mapWithKeys(fn (string $code): array => [$code => Currency::from($code)->getLabel()])->all())
                ->default($contract->currency->value)
                ->helperText(fn (Get $get): ?string => self::rateNote($contract, $get('currency'), $get('paid_on'))),
            DatePicker::make('paid_on')->label('Дата')->required()->default(today()->toDateString())->maxDate(fn () => today())->live(),
            Select::make('method')->label('Способ')->options(PaymentMethod::class)->default(PaymentMethod::Bank->value)->required()->selectablePlaceholder(false),
            TextInput::make('document')->label('Номер платёжного документа')->maxLength(100),
            TextInput::make('comment')->label('Комментарий')->maxLength(255),
        ])];
    }

    /** @return array<string, mixed> */
    public static function data(array $data): array
    {
        return [
            'amount' => Currency::parse($data['amount']),
            'currency' => $data['currency'] instanceof Currency ? $data['currency'] : Currency::from($data['currency']),
            'method' => $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
        ] + $data;
    }

    private static function rateNote(Contract $contract, mixed $currency, ?string $date): ?string
    {
        $code = $currency instanceof Currency ? $currency->value : $currency;
        if ($code === $contract->currency->value || blank($date)) {
            return null;
        }
        $rate = ExchangeRate::forDate(CarbonImmutable::parse($date));

        return $rate ? 'Пересчёт по курсу '.$rate->formatted().' за $1' : 'Нет курса доллара на эту дату';
    }
}
