<?php

namespace App\Filament\Resources;

use App\Enums\DealStage;
use App\Filament\Concerns\ReportsErrors;
use App\Filament\ContractForm;
use App\Filament\Resources\Pages\ManageDeals;
use App\Filament\SalesResource;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Unit;
use App\Services\Sales\ContractService;
use App\Services\Sales\DealService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DealResource extends SalesResource
{
    use ReportsErrors;

    protected static ?string $model = Deal::class;

    protected static ?string $modelLabel = 'сделка';

    protected static ?string $pluralModelLabel = 'Сделки';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        // Deals start on the sales grid, where the units are.
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('client.name')->label('Клиент'),
            TextEntry::make('client.phone')->label('Телефон'),
            TextEntry::make('stage')->label('Этап')->badge(),
            TextEntry::make('manager.name')->label('Менеджер'),
            TextEntry::make('total')->label('Сумма')->state(fn (Deal $record): string => $record->currency->format($record->total())),
            TextEntry::make('until')->label('Бронь до')->state(fn (Deal $record): ?string => self::deadline($record))->placeholder('Без срока'),
            TextEntry::make('comment')->label('Комментарий')->placeholder('Нет')->columnSpanFull(),
            RepeatableEntry::make('units')->label('Помещения')->columnSpanFull()->columns(3)->schema([
                TextEntry::make('title')->hiddenLabel()->state(fn (Unit $record): string => $record->block->name.' · '.$record->title()),
                TextEntry::make('area')->hiddenLabel()->suffix(' м²'),
                TextEntry::make('sum')->hiddenLabel()->state(fn (Unit $record): string => $record->currency->format((int) $record->pivot->price)),
            ]),
            RepeatableEntry::make('activities')->label('История')->columnSpanFull()->columns(3)->schema([
                TextEntry::make('created_at')->hiddenLabel()->dateTime('d.m.Y H:i'),
                TextEntry::make('event')->hiddenLabel()->state(fn (Activity $record): string => $record->label().($record->comment ? '. '.$record->comment : '')),
                TextEntry::make('user.name')->hiddenLabel()->placeholder('Система'),
            ]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['units.block', 'client', 'manager', 'reservations', 'contracts', 'activeContract']))->columns([
            TextColumn::make('id')->label('№')->sortable(),
            TextColumn::make('client.name')->label('Клиент')->searchable(),
            TextColumn::make('units_list')->label('Помещения')->wrap()
                ->state(fn (Deal $record): string => $record->units->map(fn (Unit $unit): string => $unit->block->name.' · '.$unit->title())->implode(', ')),
            TextColumn::make('total')->label('Сумма')->state(fn (Deal $record): string => $record->currency->format($record->total())),
            TextColumn::make('stage')->label('Этап')->badge(),
            TextColumn::make('until')->label('Бронь до')->state(fn (Deal $record): ?string => self::deadline($record))->placeholder('—'),
            TextColumn::make('manager.name')->label('Менеджер'),
        ])->defaultSort('id', 'desc')->filters([
            SelectFilter::make('stage')->label('Этап')->options(DealStage::class),
        ])->recordActions([ViewAction::make()->modalHeading(fn (Deal $record): string => 'Сделка № '.$record->id), ActionGroup::make(self::stageActions())]);
    }

    /** @return list<Action> */
    public static function stageActions(): array
    {
        $service = fn (): DealService => app(DealService::class);
        $at = fn (DealStage ...$stages): \Closure => fn (Deal $record): bool => in_array($record->stage, $stages, true);

        return [
            Action::make('extend')->label('Продлить бронь')->icon(Heroicon::OutlinedClock)->authorize('update')->visible($at(DealStage::Reserved))
                ->schema([self::deadlineField()])
                ->action(fn (Deal $record, array $data, Action $action) => self::attempt($action,
                    fn () => $service()->extend(auth()->user(), $record, Carbon::parse($data['until'])->endOfDay()), 'Бронь продлена')),
            Action::make('paperwork')->label('Начать оформление')->icon(Heroicon::OutlinedDocumentText)->authorize('update')->visible($at(DealStage::Reserved))
                ->requiresConfirmation()->modalDescription('Бронь перестанет сниматься автоматически.')
                ->action(fn (Deal $record, Action $action) => self::attempt($action, fn () => $service()->startPaperwork(auth()->user(), $record), 'Сделка в оформлении')),
            Action::make('contract')->label('Составить договор')->modalSubmitActionLabel('Составить')->icon(Heroicon::OutlinedDocumentPlus)->authorize('update')
                ->visible(fn (Deal $record): bool => $record->stage === DealStage::Processing && $record->activeContract === null)
                ->modalDescription(fn (Deal $record): ?string => blank($record->client->passport) || blank($record->client->address)
                    ? 'Сначала заполните паспорт и адрес прописки в карточке клиента: без них договор не создать.' : null)
                ->schema(fn (): array => ContractForm::fields())
                ->action(function (Deal $record, array $data, Action $action): void {
                    $contract = null;
                    self::attempt($action, function () use ($record, $data, &$contract): void {
                        $contract = app(ContractService::class)->draft(auth()->user(), $record, ContractForm::terms($data));
                    }, 'Договор составлен');
                    $action->redirect(ContractResource::getUrl('view', ['record' => $contract]));
                }),
            Action::make('openContract')->label('Открыть договор')->icon(Heroicon::OutlinedDocumentText)
                ->visible(fn (Deal $record): bool => $record->contracts->isNotEmpty())
                ->url(fn (Deal $record): string => ContractResource::getUrl('view', ['record' => $record->activeContract ?? $record->contracts->first()])),
            Action::make('cancel')->label('Отменить сделку')->icon(Heroicon::OutlinedXCircle)->color('danger')->authorize('update')
                ->visible(fn (Deal $record): bool => $record->stage === DealStage::Reserved || (self::isHead() && $record->stage === DealStage::Processing))
                ->modalDescription('Помещения вернутся в продажу.')
                ->schema([TextInput::make('reason')->label('Причина')->required()->maxLength(255)])
                ->action(fn (Deal $record, array $data, Action $action) => self::attempt($action,
                    fn () => $service()->cancel(auth()->user(), $record, $data['reason']), 'Сделка отменена')),
        ];
    }

    public static function deadlineField(): DatePicker
    {
        return DatePicker::make('until')->label('Бронь до конца дня')->required()
            ->default(fn (): string => now()->addDays(config('sales.reservation_days.default'))->toDateString())
            ->minDate(fn () => today())->maxDate(fn () => app(DealService::class)->maxDeadline(auth()->user()));
    }

    private static function deadline(Deal $deal): ?string
    {
        return $deal->stage === DealStage::Reserved ? $deal->reservations->max('expires_at')?->format('d.m.Y H:i') : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDeals::route('/')];
    }
}
