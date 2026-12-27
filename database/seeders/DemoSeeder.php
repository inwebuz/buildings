<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\Catalog\BlockGenerator;
use App\Support\PlanGeometry;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Fictional project for local work. Never runs in production. */
class DemoSeeder extends Seeder
{
    /** Local test accounts only: <role>@buildings.test with this password. */
    public const PASSWORD = 'demo-buildings-local';

    public function run(BlockGenerator $generator): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Демо-данные доступны только локально.');
        }

        foreach (StaffRole::cases() as $role) {
            $user = User::query()->firstOrCreate(
                ['email' => $role->value.'@buildings.test'],
                ['name' => __('catalog.role.'.$role->value, locale: 'ru'), 'password' => self::PASSWORD],
            );
            $user->syncRoles($role->value);
        }

        if (Project::query()->where('slug', 'demo')->exists()) {
            return;
        }

        $project = Project::query()->create([
            'slug' => 'demo',
            'name' => ['ru' => 'Демо-квартал', 'uz' => 'Demo mavzesi', 'en' => 'Demo Quarter'],
            'description' => [
                'ru' => 'Вымышленный проект для проверки системы. Планировки и цены не настоящие.',
                'uz' => 'Tizimni tekshirish uchun toʻqilgan loyiha. Rejalar va narxlar haqiqiy emas.',
                'en' => 'A fictional project for testing. Layouts and prices are not real.',
            ],
            'completion_date' => '2028-06-30',
            'is_published' => true,
        ]);

        $typical = $project->floorPlans()->create(['name' => 'Типовой этаж', 'geometry' => PlanGeometry::validate(DemoLayouts::apply($this->typical()))]);
        $ground = $project->floorPlans()->create(['name' => 'Первый этаж, коммерция', 'geometry' => PlanGeometry::validate($this->ground())]);

        foreach ([['А', 0, 0, 0, 9], ['Б', 46, 18, -90, 12]] as $sort => [$name, $x, $y, $rotation, $top]) {
            $block = $project->blocks()->create([
                'name' => $name, 'position_x' => $x, 'position_y' => $y, 'rotation' => $rotation, 'floor_height' => 3.1, 'sort' => $sort,
            ]);
            $generator->generate($block, [
                ['from' => 1, 'to' => 1, 'floor_plan_id' => $ground->id, 'price_per_meter' => 18_000_000 * 100],
                ['from' => 2, 'to' => $top, 'floor_plan_id' => $typical->id, 'price_per_meter' => 11_500_000 * 100],
            ], Currency::UZS);

            // Fixed pattern, so that every run and every screenshot looks the same.
            $pattern = [UnitStatus::Sold, UnitStatus::Free, UnitStatus::Free, UnitStatus::Reserved, UnitStatus::Free, UnitStatus::Sold, UnitStatus::Processing, UnitStatus::Free, UnitStatus::Free, UnitStatus::Sold, UnitStatus::Unavailable];
            foreach ($block->units()->orderBy('id')->get() as $index => $unit) {
                $unit->forceFill(['status' => $pattern[$index * 7 % count($pattern)]])->save();
            }
        }
    }

    private function typical(): array
    {
        $unit = fn (string $code, int $entrance, int $rooms, array $polygon): array => ['type' => 'apartment'] + compact('code', 'entrance', 'rooms', 'polygon');

        return [
            'outline' => $this->rect(0, 0, 38, 14.4),
            'units' => [
                $unit('1A', 1, 1, $this->rect(0, 0, 7, 6.4)),
                $unit('1B', 1, 1, $this->rect(11, 0, 18, 6.4)),
                $unit('1C', 1, 2, [[9.5, 8], [15, 8], [15, 6.4], [18, 6.4], [18, 14.4], [9.5, 14.4]]),
                $unit('1D', 1, 2, [[0, 6.4], [3, 6.4], [3, 8], [9.5, 8], [9.5, 14.4], [0, 14.4]]),
                $unit('2A', 2, 1, $this->rect(18, 0, 25, 6.4)),
                $unit('2B', 2, 2, $this->rect(29, 0, 38, 6.4)),
                $unit('2C', 2, 3, [[27, 8], [35, 8], [35, 6.4], [38, 6.4], [38, 14.4], [27, 14.4]]),
                $unit('2D', 2, 2, [[18, 6.4], [21, 6.4], [21, 8], [27, 8], [27, 14.4], [18, 14.4]]),
            ],
            'common' => $this->cores(),
        ];
    }

    private function ground(): array
    {
        $shop = fn (string $code, array $polygon): array => ['type' => 'shop', 'entrance' => null, 'rooms' => null] + compact('code', 'polygon');

        return [
            'outline' => $this->rect(0, 0, 38, 14.4),
            'units' => [
                $shop('M1', $this->rect(0, 0, 7, 6.4)),
                $shop('M2', $this->rect(11, 0, 18, 6.4)),
                $shop('M3', [[0, 6.4], [3, 6.4], [3, 8], [15, 8], [15, 6.4], [18, 6.4], [18, 14.4], [0, 14.4]]),
                $shop('M4', $this->rect(18, 0, 25, 6.4)),
                $shop('M5', $this->rect(29, 0, 38, 6.4)),
                $shop('M6', [[18, 6.4], [21, 6.4], [21, 8], [35, 8], [35, 6.4], [38, 6.4], [38, 14.4], [18, 14.4]]),
            ],
            'common' => $this->cores(),
        ];
    }

    /** Stairs, lift and corridor of both entrances. */
    private function cores(): array
    {
        return [
            ['polygon' => [[7, 0], [11, 0], [11, 6.4], [15, 6.4], [15, 8], [3, 8], [3, 6.4], [7, 6.4]]],
            ['polygon' => [[25, 0], [29, 0], [29, 6.4], [35, 6.4], [35, 8], [21, 8], [21, 6.4], [25, 6.4]]],
        ];
    }

    private function rect(float $x1, float $y1, float $x2, float $y2): array
    {
        return [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]];
    }
}
