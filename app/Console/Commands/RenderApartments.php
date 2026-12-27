<?php

namespace App\Console\Commands;

use App\Models\Unit;
use App\Services\Catalog\Availability;
use App\Services\Render\Blender;
use App\Support\ApartmentRender;
use Illuminate\Console\Command;

class RenderApartments extends Command
{
    protected $signature = 'renders:apartments
        {unit?* : Номера записей помещений; без них берутся все размеченные планировки}
        {--force : Сделать заново}
        {--only= : photos или model}
        {--quality=0.7 : От 0.1 (черновик) до 1}';

    protected $description = 'Делает фото комнат и 3D-макеты квартир с рассчитанным светом (нужен Blender)';

    public function handle(Availability $availability, Blender $blender): int
    {
        $units = Unit::query()->with('floor.plan')->when($this->argument('unit'), fn ($query, array $ids) => $query->whereKey($ids))->get();
        $shapes = $units->unique(fn (Unit $unit): string => $unit->floor->floor_plan_id.':'.$unit->plan_code)
            ->map(fn (Unit $unit): ?array => $availability->shape($unit))
            ->filter(fn (?array $shape): bool => (bool) ($shape['rooms'] ?? false))
            ->keyBy(fn (array $shape): string => ApartmentRender::folder($shape));
        $quality = (string) (float) $this->option('quality');
        $failed = 0;

        foreach ($shapes as $folder => $shape) {
            $found = ApartmentRender::find($shape);
            $jobs = array_filter(['model' => ! $found['model'], 'photos' => ! $found['photos']], fn (bool $missing): bool => $missing || $this->option('force'));
            foreach (array_keys($jobs) as $job) {
                if ($this->option('only') && $this->option('only') !== $job) {
                    continue;
                }
                $this->line("$folder: $job");
                if ($error = $blender->make('apartment', ApartmentRender::source($shape), $folder, [$job, $quality])) {
                    $this->error($error);
                    $failed++;
                }
            }
        }
        $this->info("Планировок: {$shapes->count()}, ошибок: $failed");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
