<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Catalog\Availability;
use App\Support\ApartmentRender;
use App\Support\ProjectRender;
use App\Support\ProjectScene;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RenderTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_unit_page_shows_photos_and_the_lit_model_only_when_they_are_ready(): void
    {
        $unit = $this->markedUnit();
        $this->get("/catalog/{$unit->id}")->assertOk()->assertDontSee('data-photos', false);

        $folder = ApartmentRender::folder(app(Availability::class)->shape($unit));
        $this->publish($folder, ['living.webp', 'living-small.webp', 'bath.webp', 'shell.webp', 'furniture.webp', 'shadow.png', 'model.glb']);
        Storage::disk('public')->put("$folder/model.json", '{"ground": 20}');

        $found = ApartmentRender::find(app(Availability::class)->shape($unit));
        // The bath has no small picture yet, so it waits.
        $this->assertSame(['living'], array_column($found['photos'], 'kind'));
        $this->assertSame(20, $found['model']['ground']);
        $this->get("/catalog/{$unit->id}")->assertOk()->assertSee('data-photos', false)->assertSee("$folder/living-small.webp", false);
    }

    public function test_pictures_disappear_when_the_plan_changes(): void
    {
        $scene = ProjectScene::data(Project::query()->firstOrFail());
        $folder = ProjectRender::folder($scene);

        $renamed = $scene;
        $renamed['blocks'][0]['name'] = 'New name';
        $this->assertSame($folder, ProjectRender::folder($renamed));

        $moved = $scene;
        $moved['blocks'][0]['position'][0] += 1;
        $this->assertNotSame($folder, ProjectRender::folder($moved));
    }

    public function test_scene_offers_the_lit_model_only_with_all_its_textures(): void
    {
        $project = Project::query()->firstOrFail();
        $folder = ProjectRender::folder(ProjectScene::data($project));
        $this->getJson('/projects/demo/scene')->assertOk()->assertJsonPath('render', null);

        $block = Block::query()->firstOrFail();
        Storage::disk('public')->put("$folder/model.json", json_encode(['modules' => [['key' => 'a', 'block' => $block->id, 'roof' => false, 'floors' => [1]]], 'site' => [], 'trees' => []]));
        $this->publish($folder, ['model.glb', 'a.webp', 'a-small.webp', 'site.webp', 'site-small.webp']);
        $this->getJson('/projects/demo/scene')->assertJsonPath('render', null);

        $this->publish($folder, ['sky.webp', 'sky-small.webp', 'day.webp', 'day-small.webp']);
        $this->getJson('/projects/demo/scene')->assertJsonPath('render.modules.0.key', 'a')->assertJsonStructure(['render' => ['model', 'textures' => ['a' => ['url', 'small'], 'site', 'sky']]]);
        $this->get('/projects/demo')->assertOk()->assertSee("$folder/day-small.webp", false);
    }

    public function test_commands_publish_files_and_skip_what_is_ready(): void
    {
        $this->fakeBlender();
        $unit = $this->markedUnit();

        $this->artisan('renders:apartments', ['unit' => [$unit->id], '--only' => 'photos'])->assertSuccessful();
        $folder = ApartmentRender::folder(app(Availability::class)->shape($unit));
        Storage::disk('public')->assertExists("$folder/living.webp");
        Process::assertRanTimes(fn ($process): bool => in_array('-b', $process->command, true), 1);

        $this->artisan('renders:apartments', ['unit' => [$unit->id], '--only' => 'photos'])->assertSuccessful();
        Process::assertRanTimes(fn ($process): bool => in_array('-b', $process->command, true), 1);

        $this->artisan('renders:projects', ['project' => ['demo'], '--only' => 'evening'])->assertSuccessful();
        Process::assertRan(fn ($process): bool => array_slice($process->command, -3) === ['photos', '0.7', 'evening']);
    }

    public function test_a_failed_render_changes_nothing_on_the_site(): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'no blender', exitCode: 1));
        $this->artisan('renders:projects', ['project' => ['demo']])->expectsOutputToContain('no blender')->assertFailed();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function markedUnit(): Unit
    {
        return Unit::query()->with('floor.plan')->get()->first(fn (Unit $unit): bool => (bool) (app(Availability::class)->shape($unit)['rooms'] ?? false));
    }

    private function publish(string $folder, array $names): void
    {
        foreach ($names as $name) {
            Storage::disk('public')->put("$folder/$name", 'x');
        }
    }

    /** Blender takes minutes, so the tests only check what goes in and where the result lands. */
    private function fakeBlender(): void
    {
        Process::preventStrayProcesses();
        Process::fake(function ($process) {
            if (in_array('-b', $process->command, true)) {
                $out = $process->command[array_search('--', $process->command, true) + 2];
                File::ensureDirectoryExists($out);
                File::put("$out/living.webp", 'x');
                File::put("$out/living-small.webp", 'x');
            }

            return Process::result();
        });
    }
}
