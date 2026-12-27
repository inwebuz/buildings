<?php

namespace App\Services\Catalog;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Models\Block;
use App\Models\FloorPlan;
use App\Support\PlanGeometry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BlockGenerator
{
    /**
     * Creates floors and units from marked plans. Units are numbered per type:
     * entrance by entrance, from the lowest floor up, in the plan's order.
     *
     * @param  list<array{from: int, to: int, floor_plan_id: int, price_per_meter: int|null}>  $ranges
     */
    public function generate(Block $block, array $ranges, Currency $currency): int
    {
        return DB::transaction(function () use ($block, $ranges, $currency): int {
            Block::query()->whereKey($block->getKey())->lockForUpdate()->firstOrFail();
            if ($block->floors()->exists()) {
                $this->fail('В блоке уже есть этажи. Сначала удалите их.');
            }

            $slots = [];
            $seen = [];
            foreach ($ranges as $range) {
                $plan = FloorPlan::query()->where('project_id', $block->project_id)->find($range['floor_plan_id']);
                if (! $plan?->geometry) {
                    $this->fail('План этажа не размечен или относится к другому проекту.');
                }
                if ($range['from'] > $range['to']) {
                    $this->fail('Начальный этаж больше конечного.');
                }

                foreach (range($range['from'], $range['to']) as $number) {
                    if ($number === 0 || isset($seen[$number])) {
                        $this->fail($number === 0 ? 'Нулевого этажа нет: после -1 идёт 1.' : "Этаж $number указан дважды.");
                    }
                    $seen[$number] = true;
                    $floor = $block->floors()->create(['number' => $number, 'floor_plan_id' => $plan->id]);
                    foreach ($plan->geometry['units'] as $order => $shape) {
                        $slots[] = compact('floor', 'shape', 'order') + ['price' => $range['price_per_meter']];
                    }
                }
            }

            usort($slots, fn (array $a, array $b): int => [$a['shape']['entrance'], $a['floor']->number, $a['order']]
                <=> [$b['shape']['entrance'], $b['floor']->number, $b['order']]);

            $numbers = [];
            foreach ($slots as ['floor' => $floor, 'shape' => $shape, 'price' => $price]) {
                $area = PlanGeometry::area($shape['polygon']);
                $numbers[$shape['type']] = ($numbers[$shape['type']] ?? 0) + 1;
                $block->units()->create([
                    'floor_id' => $floor->id,
                    'entrance' => $shape['entrance'],
                    'number' => (string) $numbers[$shape['type']],
                    'plan_code' => $shape['code'],
                    'type' => $shape['type'],
                    'rooms' => $shape['rooms'],
                    'area' => $area,
                    // Area has two decimals, so hundredths keep the multiplication in integers.
                    'price' => $price === null ? null : intdiv((int) round($area * 100) * $price + 50, 100),
                    'currency' => $currency,
                ]);
            }

            return count($slots);
        });
    }

    public function clear(Block $block): void
    {
        DB::transaction(function () use ($block): void {
            $statuses = $block->units()->lockForUpdate()->get(['id', 'status'])->pluck('status');
            if ($statuses->contains(fn (UnitStatus $status): bool => $status !== UnitStatus::Free)) {
                $this->fail('В блоке есть помещения, которые уже не свободны. Удалить этажи нельзя.');
            }
            $block->units()->delete();
            $block->floors()->delete();
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['block' => $message]);
    }
}
