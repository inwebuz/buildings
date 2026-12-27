<?php

namespace App\Http\Controllers;

use App\Enums\UnitStatus;
use App\Models\Block;
use App\Models\Floor;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Catalog\Availability;
use App\Support\PlanGeometry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class ProjectController extends Controller
{
    public function __construct(private readonly Availability $availability) {}

    public function index(): View
    {
        $projects = Project::query()->published()->with('blocks.floors')->orderBy('sort')->orderBy('id')->get();

        return view('home', [
            'projects' => $projects->map(fn (Project $project): array => [...$this->summary($project), 'facade' => $this->availability->facade($project)]),
        ]);
    }

    public function contacts(): View
    {
        return view('contacts', ['projects' => Project::query()->published()->orderBy('sort')->orderBy('id')->get()]);
    }

    /** One page serves project, block, floor and unit links, so any step can be shared. */
    public function show(string $slug, ?int $block = null, ?int $floor = null, ?int $unit = null): View
    {
        $project = $this->project($slug);

        if ($block !== null) {
            $blockModel = $project->blocks()->findOrFail($block);
            $floorModel = $floor === null ? null : $blockModel->floors()->where('number', $floor)->firstOrFail();
            if ($unit !== null) {
                $floorModel->units()->findOrFail($unit);
            }
        }

        $summary = $this->summary($project->load('blocks.floors'));

        return view('projects.show', [
            ...$summary,
            ...compact('block', 'floor', 'unit'),
            'layouts' => $this->availability->layouts($summary['units']),
            'canonical' => route('projects.show', $project->slug),
        ]);
    }

    /** Heavy and rarely changing part: shapes and positions. */
    public function scene(string $slug): JsonResponse
    {
        $project = $this->project($slug)->load('blocks.floors');
        $planIds = $project->blocks->flatMap->floors->pluck('floor_plan_id')->unique();

        return response()->json([
            'plans' => (object) $project->floorPlans()->whereKey($planIds)->pluck('geometry', 'id')->map(fn (array $geometry): array => [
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
                'floors' => $block->floors->map(fn (Floor $floor): array => ['number' => $floor->number, 'plan' => $floor->floor_plan_id]),
            ]),
        ]);
    }

    /** Light part: only what a buyer may see. */
    public function units(string $slug): JsonResponse
    {
        $units = $this->project($slug)->units()->with('floor')->orderBy('units.id')->get();

        return response()->json($units->map(function (Unit $unit): array {
            $status = $unit->status->forPublic();

            return [
                'id' => $unit->id,
                'block' => $unit->block_id,
                'floor' => $unit->floor->number,
                'code' => $unit->plan_code,
                'number' => $unit->number,
                'entrance' => $unit->entrance,
                'type' => $unit->type->value,
                'rooms' => $unit->rooms,
                'area' => $unit->area,
                'status' => $status->value,
                'price' => $status === UnitStatus::Free ? $unit->formattedPrice() : null,
            ];
        }));
    }

    private function summary(Project $project): array
    {
        $units = $this->availability->apartments($project);

        return [
            'project' => $project,
            'units' => $units,
            'rooms' => $this->availability->rooms($units),
            'price' => $this->availability->priceFrom($units),
            'floors' => $project->blocks->map(fn (Block $block): int => (int) $block->floors->max('number'))->max(),
        ];
    }

    private function project(string $slug): Project
    {
        return Project::query()->published()->where('slug', $slug)->firstOrFail();
    }
}
