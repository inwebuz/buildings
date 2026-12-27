<?php

namespace App\Support;

use App\Models\Block;
use App\Models\Floor;
use App\Models\Project;
use Illuminate\Support\Arr;

/** Shapes and positions of a project: the 3D model on the site and the photo renders are both made from this. */
final class ProjectScene
{
    /** @return array{plans: array<int, array>, blocks: list<array>} */
    public static function data(Project $project): array
    {
        $project->loadMissing('blocks.floors');
        $planIds = $project->blocks->flatMap->floors->pluck('floor_plan_id')->unique();

        return [
            'plans' => $project->floorPlans()->whereKey($planIds)->orderBy('id')->pluck('geometry', 'id')->map(fn (array $geometry): array => [
                ...$geometry,
                // Rooms are shown on the unit page only; the building needs just the windows.
                'units' => array_map(fn (array $unit): array => [
                    ...Arr::except($unit, 'layout'), 'windows' => PlanGeometry::facadeOpenings($unit),
                ], $geometry['units']),
            ])->all(),
            'blocks' => $project->blocks->map(fn (Block $block): array => [
                'id' => $block->id,
                'name' => $block->name,
                'position' => [$block->position_x, $block->position_y],
                'rotation' => $block->rotation,
                'floorHeight' => $block->floor_height,
                'floors' => $block->floors->map(fn (Floor $floor): array => ['number' => $floor->number, 'plan' => $floor->floor_plan_id])->all(),
            ])->values()->all(),
        ];
    }
}
