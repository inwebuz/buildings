<?php

namespace App\Filament\Resources;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Pages\ManagePayments;
use App\Filament\SalesResource;
use App\Models\Payment;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The common journal. Entries are made and reversed on the contract page. */
class PaymentResource extends SalesResource
{
    protected static ?string $model = Payment::class;

    protected static ?string $modelLabel = 'оплата';

    protected static ?string $pluralModelLabel = 'Оплаты';

    protected static string|\UnitEnum|null $navigationGroup = 'Деньги';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['contract.deal.client', 'user']))->columns([
            TextColumn::make('paid_on')->label('Дата')->date('d.m.Y')->sortable(),
            TextColumn::make('kind')->label('Запись'),
            TextColumn::make('contract.number')->label('Договор')->searchable(),
            TextColumn::make('contract.deal.client.name')->label('Клиент')->searchable(),
            TextColumn::make('amount')->label('Сумма')->alignEnd()->sortable()->state(fn (Payment $record): string => $record->currency->format($record->amount)),
            TextColumn::make('method')->label('Способ'),
            TextColumn::make('document')->label('Документ')->searchable()->placeholder('—'),
            TextColumn::make('comment')->label('Комментарий')->wrap()->placeholder('—'),
            TextColumn::make('user.name')->label('Внёс'),
        ])->defaultSort('id', 'desc')->filters([
            Filter::make('period')->schema([DatePicker::make('from')->label('С'), DatePicker::make('to')->label('По')])
                ->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('paid_on', '>=', $date))
                    ->when($data['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('paid_on', '<=', $date))),
            SelectFilter::make('kind')->label('Запись')->options(PaymentKind::class),
            SelectFilter::make('method')->label('Способ')->options(PaymentMethod::class),
        ])->recordUrl(fn (Payment $record): string => ContractResource::getUrl('view', ['record' => $record->contract_id]));
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayments::route('/')];
    }
}
