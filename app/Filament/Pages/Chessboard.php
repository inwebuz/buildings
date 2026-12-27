<?php

namespace App\Filament\Pages;

use App\Enums\LeadStatus;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Filament\Concerns\ReportsErrors;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\DealResource;
use App\Models\Block;
use App\Models\Client;
use App\Models\Lead;
use App\Models\Unit;
use App\Services\Sales\DealService;
use App\Services\Sales\PriceService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class Chessboard extends Page
{
    use ReportsErrors;

    protected static ?string $title = 'Шахматка';

    protected static string|\UnitEnum|null $navigationGroup = 'Продажи';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.chessboard';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url(as: 'block')]
    public ?int $blockId = null;

    #[Url(as: 'unit')]
    public ?int $unitId = null;

    #[Url(as: 'lead')]
    public ?int $leadId = null;

    public string $type = '';

    public string $rooms = '';

    public string $status = '';

    /** @var list<int> */
    public array $basket = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager, StaffRole::Accountant) ?? false;
    }

    public function mount(): void
    {
        $this->blockId = $this->blocks->firstWhere('id', $this->blockId)?->id ?? $this->blocks->first()?->id;
    }

    /** @return Collection<int, Block> */
    #[Computed]
    public function blocks(): Collection
    {
        return Block::query()->with('project')->orderBy('project_id')->orderBy('sort')->orderBy('id')->get();
    }

    /** @return Collection<int, Unit> */
    #[Computed]
    public function units(): Collection
    {
        return Unit::query()->where('block_id', $this->blockId)->with(['floor', 'activeReservation.deal.client'])->orderBy('id')->get();
    }

    #[Computed]
    public function selected(): ?Unit
    {
        return $this->unitId === null ? null : Unit::query()->where('block_id', $this->blockId)
            ->with(['block.project', 'floor', 'activeReservation.deal.client', 'activeReservation.deal.manager', 'priceChanges.user'])->find($this->unitId);
    }

    #[Computed]
    public function lead(): ?Lead
    {
        return $this->leadId === null ? null : Lead::query()->visibleTo(auth()->user())
            ->whereIn('status', [LeadStatus::New, LeadStatus::InProgress])->with('client')->find($this->leadId);
    }

    /** @return Collection<int, Unit> */
    #[Computed]
    public function basketUnits(): Collection
    {
        return Unit::query()->whereKey($this->basket)->with('block')->orderBy('id')->get();
    }

    public function updatedBlockId(): void
    {
        $this->unitId = null;
    }

    public function choose(int $id): void
    {
        $this->unitId = $this->unitId === $id ? null : $id;
        unset($this->selected);
    }

    public function toggleBasket(int $id): void
    {
        $this->basket = in_array($id, $this->basket, true)
            ? array_values(array_diff($this->basket, [$id]))
            : array_slice([...$this->basket, $id], 0, 20);
        unset($this->basketUnits);
    }

    public function matches(Unit $unit): bool
    {
        return ($this->type === '' || $unit->type->value === $this->type)
            && ($this->rooms === '' || ($this->rooms === '4' ? $unit->rooms >= 4 : $unit->rooms === (int) $this->rooms))
            && ($this->status === '' || $unit->status->value === $this->status);
    }

    public function canSell(): bool
    {
        return auth()->user()->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager);
    }

    protected function getViewData(): array
    {
        // Floors that have only units without an entrance (shops, parking) take the whole row,
        // so the extra column appears only when a floor mixes both kinds.
        $entrances = $this->units->groupBy('floor_id')
            ->reject(fn ($units): bool => $units->every(fn (Unit $unit): bool => $unit->entrance === null))
            ->flatten()->pluck('entrance')->unique()->sortBy(fn (?int $entrance): int => $entrance ?? PHP_INT_MAX)->values();

        return [
            'entrances' => $entrances,
            'floors' => $this->units->groupBy('floor.number')->sortKeysDesc(),
            'totals' => collect(UnitStatus::cases())->map(fn (UnitStatus $status): array => [
                'status' => $status, 'count' => $this->units->where('status', $status)->count(),
            ]),
            'types' => UnitType::cases(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [$this->pricesAction()];
    }

    public function reserveAction(): Action
    {
        return Action::make('reserve')->label('Забронировать')->icon(Heroicon::OutlinedLockClosed)
            ->visible(fn (): bool => $this->canSell())
            ->modalHeading('Новая бронь')->modalSubmitActionLabel('Забронировать')
            ->modalDescription(fn (): string => Unit::query()->whereKey($this->unitsToReserve())->with('block')->get()
                ->map(fn (Unit $unit): string => $unit->block->name.' · '.$unit->title().' — '.($unit->formattedPrice() ?? 'нет цены'))->implode('; '))
            ->schema([
                ClientResource::select()->default(fn (): ?int => $this->lead?->client_id)
                    ->createOptionForm(ClientResource::contactFields())
                    ->createOptionUsing(fn (array $data): int => Client::query()->create(ClientResource::withManager($data))->id),
                DealResource::deadlineField(),
                Textarea::make('comment')->label('Комментарий')->maxLength(2000),
            ])
            ->action(function (array $data, Action $action): void {
                self::attempt($action, fn () => app(DealService::class)->open(
                    auth()->user(), Client::query()->visibleTo(auth()->user())->findOrFail($data['client_id']), $this->unitsToReserve(),
                    Carbon::parse($data['until'])->endOfDay(), $this->lead, $data['comment'] ?? null,
                ), 'Бронь создана');
                $this->basket = [];
                $this->leadId = null;
                $this->refreshBoard();
            });
    }

    public function withdrawAction(): Action
    {
        return $this->availabilityAction('withdraw', 'Снять с продажи', UnitStatus::Free);
    }

    public function returnToSaleAction(): Action
    {
        return $this->availabilityAction('returnToSale', 'Вернуть в продажу', UnitStatus::Unavailable);
    }

    private function availabilityAction(string $method, string $label, UnitStatus $from): Action
    {
        return Action::make($method)->label($label)->color('gray')->requiresConfirmation()
            ->visible(fn (): bool => DealResource::isHead() && $this->selected?->status === $from)
            ->action(function (Action $action) use ($method): void {
                self::attempt($action, fn () => app(DealService::class)->{$method}(auth()->user(), $this->selected), 'Готово');
                $this->refreshBoard();
            });
    }

    private function pricesAction(): Action
    {
        return Action::make('prices')->label('Изменить цены')->icon(Heroicon::OutlinedReceiptPercent)->color('gray')
            ->visible(fn (): bool => DealResource::isHead() && $this->blockId !== null)
            ->modalDescription('Изменятся цены свободных и снятых с продажи помещений этого блока. Брони и продажи не затрагиваются.')
            ->schema([
                TextInput::make('percent')->label('На сколько процентов')->helperText('Например, 3 или -1,5')->required()
                    ->regex('/^[+-]?\d{1,3}([.,]\d{1,2})?$/'),
                Select::make('type')->label('Тип помещений')->options(UnitType::class)->placeholder('Все'),
                Select::make('round')->label('Округлить до')->options([1 => '1', 100 => '100', 1000 => '1 000', 100000 => '100 000', 1000000 => '1 000 000'])->default(1)->required()
                    ->helperText('В целых единицах валюты цены'),
            ])
            ->action(function (array $data, Action $action): void {
                $type = $data['type'] instanceof UnitType ? $data['type']->value : $data['type'];
                $ids = $this->units->when($type, fn ($units) => $units->filter(fn (Unit $unit): bool => $unit->type->value === $type))->modelKeys();
                self::attempt($action, fn () => app(PriceService::class)->changeByPercent(
                    $ids, (int) round((float) str_replace(',', '.', $data['percent']) * 100), (int) $data['round'],
                ), 'Цены пересчитаны');
                $this->refreshBoard();
            });
    }

    /** @return list<int> */
    private function unitsToReserve(): array
    {
        return $this->basket !== [] ? $this->basket : array_filter([$this->unitId]);
    }

    private function refreshBoard(): void
    {
        unset($this->units, $this->selected, $this->basketUnits, $this->lead);
    }
}
