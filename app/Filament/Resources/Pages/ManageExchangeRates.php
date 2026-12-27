<?php

namespace App\Filament\Resources\Pages;

use App\Enums\Currency;
use App\Filament\Concerns\ReportsErrors;
use App\Filament\MoneyInput;
use App\Filament\Resources\ExchangeRateResource;
use App\Models\ExchangeRate;
use App\Services\Sales\ExchangeRateService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageExchangeRates extends ManageRecords
{
    use ReportsErrors;

    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        $allowed = fn (): bool => auth()->user()->can('create', ExchangeRate::class);

        return [
            Action::make('fetch')->label('Загрузить с сайта ЦБ')->icon(Heroicon::OutlinedArrowPath)->color('gray')->visible($allowed)
                ->action(fn (Action $action) => self::attempt($action, fn () => app(ExchangeRateService::class)->fetch(), 'Курс загружен')),
            Action::make('set')->label('Ввести вручную')->visible($allowed)
                ->modalDescription('Если на эту дату курс уже есть, он заменится. На готовые договоры и оплаты это не влияет.')
                ->schema([
                    DatePicker::make('date')->label('Дата')->required()->default(today()->toDateString())->maxDate(fn () => today()->addDay()),
                    MoneyInput::make('usd')->label('Сумов за $1')->required()
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if ((Currency::parse((string) $value) ?? 0) < 1_000_00) {
                                $fail('Проверьте курс: он похож на ошибку.');
                            }
                        }),
                ])
                ->action(fn (array $data, Action $action) => self::attempt($action,
                    fn () => app(ExchangeRateService::class)->set(auth()->user(), $data['date'], Currency::parse($data['usd'])), 'Курс сохранён')),
        ];
    }
}
