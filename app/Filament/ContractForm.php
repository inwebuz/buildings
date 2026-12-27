<?php

namespace App\Filament;

use App\Enums\Currency;
use App\Models\Deal;
use App\Services\Sales\ContractService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Validation\ValidationException;

/** Terms of a new contract with the payment schedule counted on the go. */
class ContractForm
{
    public static function fields(): array
    {
        $currencies = array_values(array_filter(Currency::cases(), fn (Currency $currency): bool => in_array($currency->value, config('sales.contract_currencies'), true)));

        return [Grid::make(2)->schema([
            TextInput::make('number')->label('Номер договора')->placeholder('Автоматически')->maxLength(50)->live(onBlur: true),
            DatePicker::make('date')->label('Дата договора')->required()->default(today()->toDateString())->maxDate(fn () => today())->live(),
            Select::make('currency')->label('Валюта договора')->required()->selectablePlaceholder(false)->live()
                ->options(collect($currencies)->mapWithKeys(fn (Currency $currency): array => [$currency->value => $currency->getLabel()])->all())
                ->default($currencies[0]->value),
            TextInput::make('adjustment')->label('Скидка или наценка, %')->placeholder('0')->helperText('Скидка −5, наценка 3,5')
                ->regex('/^[+\-−]?\d{1,2}([.,]\d{1,2})?$/u')->live(onBlur: true)->visible(fn (): bool => SalesResource::isHead()),
            TextInput::make('months')->label('Рассрочка, месяцев')->helperText('0 — вся сумма одним платежом')->required()
                ->integer()->minValue(0)->maxValue(config('sales.instalment.max_months'))->default(config('sales.instalment.months'))->live(onBlur: true),
            MoneyInput::make('down_payment')->label('Первый взнос')->required()->live(onBlur: true)
                ->visible(fn (Get $get): bool => (int) $get('months') > 0)
                ->default(fn (Deal $record): string => self::defaultDown($record)),
            DatePicker::make('first_due')->label('Срок первого платежа')->required()->default(today()->toDateString())->live()->columnSpanFull(),
            View::make('filament.contract-quote')->columnSpanFull()->viewData(fn (Get $get, Deal $record): array => self::preview($get, $record)),
        ])];
    }

    /** @return array<string, mixed> */
    public static function terms(array $data): array
    {
        $months = (int) $data['months'];

        return [
            'number' => $data['number'] ?? null, 'date' => $data['date'], 'first_due' => $data['first_due'], 'months' => $months,
            'currency' => $data['currency'] instanceof Currency ? $data['currency'] : Currency::from($data['currency']),
            'adjustment' => self::basisPoints($data['adjustment'] ?? null),
            'down_payment' => $months === 0 ? null : Currency::parse((string) ($data['down_payment'] ?? '')),
        ];
    }

    private static function preview(Get $get, Deal $deal): array
    {
        $data = [];
        foreach (['number', 'date', 'first_due', 'months', 'currency', 'adjustment', 'down_payment'] as $field) {
            $data[$field] = $get($field);
        }
        if (blank($data['date']) || blank($data['first_due']) || blank($data['currency'])) {
            return ['quote' => null, 'error' => 'Заполните даты.'];
        }
        try {
            $terms = self::terms($data);

            return ['quote' => app(ContractService::class)->quote($deal, $terms), 'currency' => $terms['currency'], 'error' => null];
        } catch (ValidationException $exception) {
            return ['quote' => null, 'error' => $exception->getMessage()];
        }
    }

    private static function defaultDown(Deal $deal): string
    {
        $terms = ['months' => 0, 'date' => today()->toDateString(), 'first_due' => today()->toDateString(),
            'currency' => config('sales.contract_currencies')[0]];
        try {
            $total = app(ContractService::class)->quote($deal, self::terms($terms))['total'];
        } catch (ValidationException) {
            return '';
        }

        // Whole currency units.
        return MoneyInput::text(intdiv($total * config('sales.instalment.down_percent'), 100 * Currency::MINOR_UNITS) * Currency::MINOR_UNITS);
    }

    private static function basisPoints(?string $percent): int
    {
        return (int) round((float) str_replace([',', '−'], ['.', '-'], (string) $percent) * 100);
    }
}
