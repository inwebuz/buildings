<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Pages\ManageExchangeRates;
use App\Models\ExchangeRate;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExchangeRateResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = ExchangeRate::class;

    protected static ?string $modelLabel = 'курс';

    protected static ?string $pluralModelLabel = 'Курс доллара';

    protected static string|\UnitEnum|null $navigationGroup = 'Деньги';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('date')->label('Дата')->date('d.m.Y')->sortable(),
            TextColumn::make('usd')->label('За $1')->state(fn (ExchangeRate $record): string => $record->formatted()),
            TextColumn::make('source')->label('Источник')->state(fn (ExchangeRate $record): string => $record->source === 'cbu' ? 'Центральный банк' : 'Введён вручную: '.($record->user?->name ?? '')),
        ])->defaultSort('date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageExchangeRates::route('/')];
    }
}
