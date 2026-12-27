<?php

namespace App\Services\Catalog;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Block;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Support\PlanGeometry;
use Illuminate\Support\Collection;

/** What a buyer can choose from right now. Contains free apartments only. */
class Availability
{
    /** @return Collection<int, Unit> */
    public function apartments(Project $project): Collection
    {
        return $project->units()->with('floor.plan')->where('units.type', UnitType::Apartment)
            ->where('units.status', UnitStatus::Free)->orderBy('units.id')->get();
    }

    /** Apartments of every block, floor by floor from the top: a drawing of the building made of data. */
    public function facade(Project $project): Collection
    {
        $units = $project->units()->where('units.type', UnitType::Apartment)->orderBy('entrance')->orderBy('plan_code')->get()->groupBy('floor_id');

        return $project->blocks->map(fn (Block $block): array => [
            'block' => $block,
            'floors' => $block->floors->filter(fn (Floor $floor): bool => $units->has($floor->id))->sortByDesc('number')
                ->map(fn (Floor $floor): array => ['number' => $floor->number, 'units' => $units[$floor->id]])->values(),
        ])->filter(fn (array $item): bool => $item['floors']->isNotEmpty())->values();
    }

    /** @param Collection<int, Unit> $units */
    public function rooms(Collection $units): Collection
    {
        return $units->whereNotNull('rooms')->groupBy(fn (Unit $unit): int => min($unit->rooms, 4))->sortKeys()
            ->map(fn (Collection $group, int $rooms): array => [
                'rooms' => $rooms,
                'count' => $group->count(),
                'min_area' => $group->min('area'),
                'max_area' => $group->max('area'),
                'price' => $this->priceFrom($group),
            ])->values();
    }

    /** One entry per size and outline, the smallest first. Mirrored apartments count as the same one. */
    public function layouts(Collection $units): Collection
    {
        $shapes = [];
        $shape = function (Unit $unit) use (&$shapes): ?array {
            return $shapes[$unit->floor->floor_plan_id.':'.$unit->plan_code] ??= $this->shape($unit);
        };

        return $units->groupBy(fn (Unit $unit): string => implode(':', [$unit->rooms, $unit->area, $shape($unit)['key'] ?? '']))
            ->map(function (Collection $group) use ($shape): ?array {
                $unit = $this->cheapest($group) ?? $group->first();
                $found = $shape($unit);

                return $found === null ? null : [
                    'unit' => $unit,
                    ...$found,
                    'count' => $group->count(),
                    'price' => $this->priceFrom($group),
                ];
            })->filter()->sortBy(fn (array $layout): float => $layout['unit']->area)->values();
    }

    /** The outline moved to the zero point, with its overall size in metres. */
    public function shape(Unit $unit): ?array
    {
        $shape = collect($unit->floor->plan->geometry['units'] ?? [])->firstWhere('code', $unit->plan_code);
        if ($shape === null) {
            return null;
        }
        [$left, $top] = [min(array_column($shape['polygon'], 0)), min(array_column($shape['polygon'], 1))];
        $move = fn (array $points): array => array_map(fn (array $point): array => [round($point[0] - $left, 3), round($point[1] - $top, 3)], $points);
        $polygon = $move($shape['polygon']);
        [$width, $depth] = [max(array_column($polygon, 0)), max(array_column($polygon, 1))];

        return [
            'outline' => $move($unit->floor->plan->geometry['outline']),
            'polygon' => $polygon, 'width' => $width, 'depth' => $depth, 'key' => count($polygon).':'.$width.'x'.$depth,
            'rooms' => array_map(fn (array $room): array => [
                'kind' => $room['kind'],
                'area' => $room['area'] ?? PlanGeometry::area($room['polygon']),
                'polygon' => $move($room['polygon']),
            ], $shape['layout']['rooms'] ?? []),
            'openings' => array_map(fn (array $opening): array => [...$opening, 'line' => $move($opening['line'])], $shape['layout']['openings'] ?? []),
        ];
    }

    public function priceFrom(Collection $units): ?string
    {
        return $this->cheapest($units)?->formattedPrice();
    }

    /** Sums and dollars are not compared with each other: the first currency that has prices wins. */
    private function cheapest(Collection $units): ?Unit
    {
        foreach (Currency::cases() as $currency) {
            $unit = $units->where('currency', $currency)->whereNotNull('price')->sortBy('price')->first();
            if ($unit) {
                return $unit;
            }
        }

        return null;
    }
}
