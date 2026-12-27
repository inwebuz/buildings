<?php

namespace App\Filament\Resources;

use App\Enums\ContractStatus;
use App\Filament\Resources\Pages\ListContracts;
use App\Filament\Resources\Pages\ViewContract;
use App\Filament\SalesResource;
use App\Models\Contract;
use App\Models\Unit;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractResource extends SalesResource
{
    protected static ?string $model = Contract::class;

    protected static ?string $modelLabel = 'договор';

    protected static ?string $pluralModelLabel = 'Договоры';

    protected static string|\UnitEnum|null $navigationGroup = 'Деньги';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        // Contracts are made from a deal.
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Contract::query()->visibleTo(auth()->user())->overdue()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Договоры с просрочкой';
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->withBalance()->with(['deal.client', 'deal.manager', 'deal.units.block']))->columns([
            TextColumn::make('number')->label('Номер')->searchable()->sortable(),
            TextColumn::make('date')->label('Дата')->date('d.m.Y')->sortable(),
            TextColumn::make('deal.client.name')->label('Клиент')->searchable(),
            TextColumn::make('units')->label('Помещения')->wrap()->state(fn (Contract $record): string => self::units($record)),
            TextColumn::make('status')->label('Статус')->badge(),
            TextColumn::make('total')->label('Сумма')->alignEnd()->state(fn (Contract $record): string => $record->money($record->total)),
            TextColumn::make('paid')->label('Оплачено')->alignEnd()->state(fn (Contract $record): string => $record->money($record->paid())),
            TextColumn::make('overdue')->label('Просрочено')->alignEnd()->color('danger')->placeholder('—')
                ->state(fn (Contract $record): ?string => $record->overdue() ? $record->money($record->overdue()) : null),
            TextColumn::make('deal.manager.name')->label('Менеджер')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('id', 'desc')->filters([
            SelectFilter::make('status')->label('Статус')->options(ContractStatus::class),
            Filter::make('overdue')->label('Только с просрочкой')->query(fn (Builder $query) => $query->overdue()),
        ])->recordUrl(fn (Contract $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function units(Contract $contract): string
    {
        return $contract->deal->units->map(fn (Unit $unit): string => $unit->block->name.' · '.$unit->title())->implode(', ');
    }

    public static function getPages(): array
    {
        return ['index' => ListContracts::route('/'), 'view' => ViewContract::route('/{record}')];
    }
}
