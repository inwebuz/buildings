<?php

namespace App\Console\Commands;

use App\Models\Unit;
use App\Support\PlanGeometry;
use Illuminate\Console\Command;

class CheckCatalog extends Command
{
    protected $signature = 'catalog:check {--tolerance=5 : Допустимое расхождение площади, %}';

    protected $description = 'Сверяет помещения с контурами на планах этажей';

    public function handle(): int
    {
        $problems = [];
        $total = 0;
        $units = Unit::query()->with(['block.project', 'floor.plan'])->lazyById();
        $used = [];
        $floors = [];
        foreach ($units as $unit) {
            $total++;
            $floors[$unit->floor_id] = $unit->floor;
            $used[$unit->floor_id][] = $unit->plan_code;
            $name = "{$unit->block->name}, этаж {$unit->floor->number}, № {$unit->number}";
            $shape = collect($unit->floor->plan->geometry['units'] ?? [])->firstWhere('code', $unit->plan_code);
            if (! $shape) {
                $problems[] = "$name: нет контура {$unit->plan_code}";

                continue;
            }
            $area = PlanGeometry::area($shape['polygon']);
            if (abs($area - $unit->area) / max($unit->area, 0.01) * 100 > (float) $this->option('tolerance')) {
                $problems[] = "$name: площадь {$unit->area} м², на плане $area м²";
            }
        }
        foreach ($floors as $id => $floor) {
            foreach (array_diff(array_column($floor->plan->geometry['units'] ?? [], 'code'), $used[$id]) as $code) {
                $problems[] = "{$floor->block->name}, этаж {$floor->number}: контур $code без помещения";
            }
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }
        $this->info("Проверено помещений: $total, проблем: ".count($problems));

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
