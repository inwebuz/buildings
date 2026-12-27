<?php

namespace App\Services\Catalog;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Filters of the public search page. Values that make no sense are ignored: a link must always open. */
final readonly class UnitSearch
{
    public const array SORTS = ['price', '-price', 'area', '-area'];

    /** The last value means "this many or more". */
    public const array ROOMS = [1, 2, 3, 4];

    private const int PER_PAGE = 24;

    private function __construct(
        public UnitType $type,
        public ?string $project,
        public array $rooms,
        public Currency $currency,
        public ?float $priceTo,
        public ?float $areaFrom,
        public ?float $areaTo,
        public ?int $floorFrom,
        public ?int $floorTo,
        public string $sort,
    ) {}

    public static function fromQuery(array $query): self
    {
        $number = function (string $key) use ($query): ?float {
            $value = $query[$key] ?? null;
            $value = is_scalar($value) ? str_replace([',', ' '], ['.', ''], (string) $value) : '';

            // The upper limit keeps the value inside the range of the price column.
            return is_numeric($value) && $value >= -100 && $value <= 1_000_000_000 ? (float) $value : null;
        };
        $text = fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';
        $floor = fn (string $key): ?int => $number($key) === null ? null : (int) $number($key);
        $rooms = array_filter((array) ($query['rooms'] ?? []), is_scalar(...));

        return new self(
            type: UnitType::tryFrom($text('type')) ?? UnitType::Apartment,
            project: $text('project') ?: null,
            rooms: array_values(array_intersect(self::ROOMS, array_map(intval(...), $rooms))),
            currency: Currency::tryFrom($text('currency')) ?? Currency::UZS,
            priceTo: $number('price_to'),
            areaFrom: $number('area_from'),
            areaTo: $number('area_to'),
            floorFrom: $floor('floor_from'),
            floorTo: $floor('floor_to'),
            sort: in_array($text('sort'), self::SORTS, true) ? $text('sort') : self::SORTS[0],
        );
    }

    /** Free units of published projects. */
    public static function available(): Builder
    {
        return Unit::query()->where('units.status', UnitStatus::Free)->whereHas('block.project', fn (Builder $query) => $query->published());
    }

    public function query(): Builder
    {
        $descending = str_starts_with($this->sort, '-') ? 'desc' : 'asc';
        $rooms = $this->type === UnitType::Apartment ? $this->rooms : [];
        $most = max(self::ROOMS);

        return self::available()->with(['floor.plan', 'block.project'])
            ->where('units.type', $this->type)
            ->when($this->project, fn (Builder $query) => $query->whereHas('block.project', fn (Builder $query) => $query->where('slug', $this->project)))
            ->when($rooms, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereIn('rooms', $rooms)
                ->when(in_array($most, $rooms, true), fn (Builder $query) => $query->orWhere('rooms', '>', $most))))
            ->when($this->priceTo !== null, fn (Builder $query) => $query->where('currency', $this->currency)->where('price', '<=', $this->priceLimit()))
            ->when($this->areaFrom !== null, fn (Builder $query) => $query->where('area', '>=', $this->areaFrom))
            ->when($this->areaTo !== null, fn (Builder $query) => $query->where('area', '<=', $this->areaTo))
            ->when($this->floorFrom !== null, fn (Builder $query) => $query->whereHas('floor', fn (Builder $query) => $query->where('number', '>=', $this->floorFrom)))
            ->when($this->floorTo !== null, fn (Builder $query) => $query->whereHas('floor', fn (Builder $query) => $query->where('number', '<=', $this->floorTo)))
            ->when(
                str_ends_with($this->sort, 'price'),
                // Sums and dollars are not mixed, units without a price go last.
                fn (Builder $query) => $query->orderByRaw('price is null')->orderByDesc('currency')->orderBy('price', $descending),
                fn (Builder $query) => $query->orderBy('area', $descending)->orderByRaw('price is null')->orderBy('price'),
            )->orderBy('units.id');
    }

    /** What the filter form can offer: only values that lead somewhere. */
    public function options(): array
    {
        $types = self::available()->distinct()->pluck('units.type')->push(UnitType::Apartment, $this->type)->unique();
        $currencies = self::available()->whereNotNull('price')->distinct()->pluck('currency');

        return [
            'types' => collect(UnitType::cases())->filter(fn (UnitType $type): bool => $types->contains($type)),
            'currencies' => collect(Currency::cases())->filter(fn (Currency $currency): bool => $currencies->contains($currency))->values(),
            'projects' => Project::query()->published()->orderBy('sort')->orderBy('id')->get(),
        ];
    }

    public function results(): LengthAwarePaginator
    {
        return $this->query()->paginate(self::PER_PAGE)->withQueryString();
    }

    /** Other free units closest in size, the same number of rooms first. */
    public static function similar(Unit $unit, int $limit = 4): Collection
    {
        return self::available()->with(['floor.plan', 'block.project'])
            ->where('units.type', $unit->type)->whereKeyNot($unit->id)
            ->orderByRaw('case when rooms = ? then 0 else 1 end', [$unit->rooms])
            ->orderByRaw('abs(area - ?)', [$unit->area])
            ->orderByRaw('abs(coalesce(price, 0) - ?)', [$unit->price ?? 0])
            ->orderBy('units.id')->limit($limit)->get();
    }

    /** Sums are typed in millions, dollars as they are. */
    private function priceLimit(): int
    {
        return (int) round($this->priceTo * ($this->currency === Currency::UZS ? 1_000_000 : 1) * Currency::MINOR_UNITS);
    }

    public function hasMore(): bool
    {
        return array_filter([$this->areaFrom, $this->areaTo, $this->floorFrom, $this->floorTo], fn ($value): bool => $value !== null) !== [];
    }
}
