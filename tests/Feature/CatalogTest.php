<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Filament\Resources\Pages\ManageBlocks;
use App\Filament\Resources\Pages\ManageProjects;
use App\Filament\Resources\Pages\ManageUnits;
use App\Filament\Resources\Pages\MarkupFloorPlan;
use App\Models\Block;
use App\Models\FloorPlan;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Catalog\BlockGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private function staff(StaffRole $role): User
    {
        return User::query()->where('email', $role->value.'@buildings.test')->firstOrFail();
    }

    public function test_generator_numbers_units_by_entrance_and_floor(): void
    {
        $block = Block::query()->firstOrFail();

        $this->assertSame(6 + 8 * 8, $block->units()->count());
        $second = $block->units()->where(['type' => 'apartment', 'entrance' => 2])->orderBy('id')->firstOrFail();
        $this->assertSame('33', $second->number);
        $this->assertSame(2, $second->floor->number);

        $unit = $block->units()->where(['type' => 'apartment', 'number' => '1'])->firstOrFail();
        $this->assertSame(44.8, $unit->area);
        $this->assertSame(44_80 * 11_500_000, $unit->price);
        $this->artisan('catalog:check')->assertSuccessful();
    }

    public function test_generator_leaves_nothing_behind_after_an_error(): void
    {
        $project = Project::query()->firstOrFail();
        $block = $project->blocks()->create(['name' => 'X']);
        $plan = $project->floorPlans()->firstOrFail()->id;
        $range = fn (int $from, int $to): array => ['from' => $from, 'to' => $to, 'floor_plan_id' => $plan, 'price_per_meter' => null];

        foreach ([[$range(1, 3), $range(3, 4)], [$range(-1, 1)], [$range(5, 2)]] as $ranges) {
            try {
                app(BlockGenerator::class)->generate($block, $ranges, Currency::USD);
                $this->fail('Exception expected');
            } catch (ValidationException) {
                $this->assertSame(0, $block->floors()->count());
            }
        }
        $this->assertSame(16, app(BlockGenerator::class)->generate($block, [$range(-1, -1), $range(1, 1)], Currency::USD));
        app(BlockGenerator::class)->clear($block);
        $this->assertSame(0, $block->units()->count());
    }

    public function test_block_with_sold_units_cannot_be_cleared(): void
    {
        $this->expectException(ValidationException::class);
        app(BlockGenerator::class)->clear(Block::query()->firstOrFail());
    }

    public function test_plan_keeps_shapes_that_units_use(): void
    {
        $plan = FloorPlan::query()->firstOrFail();
        $geometry = $plan->geometry;
        array_pop($geometry['units']);
        $this->expectException(ValidationException::class);
        $plan->saveGeometry($geometry);
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $unit = Unit::query()->where('status', UnitStatus::Free)->firstOrFail();
        $unit->update(['status' => UnitStatus::Sold, 'rooms' => 5]);
        $this->assertSame(UnitStatus::Free, $unit->fresh()->status);
    }

    public function test_public_data_hides_internal_status_and_prices(): void
    {
        $units = collect($this->getJson('/projects/demo/units')->assertOk()->json());

        $this->assertCount(Unit::query()->count(), $units);
        $this->assertNotContains('processing', $units->pluck('status'));
        $this->assertTrue($units->where('status', '!=', 'free')->every(fn (array $unit): bool => $unit['price'] === null));
        $this->assertTrue($units->where('status', 'free')->every(fn (array $unit): bool => $unit['price'] !== null));
        $this->assertSame(
            ['id', 'block', 'floor', 'code', 'number', 'entrance', 'type', 'rooms', 'area', 'status', 'price'],
            array_keys($units->first()),
        );
    }

    public function test_every_selection_step_has_its_own_link(): void
    {
        $unit = Unit::query()->with('floor')->firstOrFail();
        $base = '/projects/demo';
        $floor = "$base/blocks/{$unit->block_id}/{$unit->floor->number}";
        foreach (['/', $base, "$base/blocks/{$unit->block_id}", $floor, "$floor/{$unit->id}", "$base/scene"] as $url) {
            $this->get($url)->assertOk();
        }
        $foreign = Unit::query()->where('block_id', '!=', $unit->block_id)->firstOrFail();
        $this->get("$floor/{$foreign->id}")->assertNotFound();
        $this->get("$base/blocks/{$unit->block_id}/99")->assertNotFound();

        Project::query()->update(['is_published' => false]);
        foreach ([$base, "$base/scene", "$base/units"] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public static function access(): array
    {
        return [
            [StaffRole::Admin, true, true, true], [StaffRole::SalesHead, false, true, false], [StaffRole::Manager, false, false, false],
            [StaffRole::Accountant, false, false, false], [StaffRole::Editor, true, false, false],
        ];
    }

    #[DataProvider('access')]
    public function test_roles(StaffRole $role, bool $catalog, bool $prices, bool $users): void
    {
        $user = $this->staff($role);
        $this->actingAs($user);
        foreach (['projects', 'blocks', 'floor-plans', 'units'] as $page) {
            $this->get("/admin/$page")->assertOk();
        }
        $this->get('/admin/users')->assertStatus($users ? 200 : 403);
        $this->get('/admin/floor-plans/'.FloorPlan::query()->firstOrFail()->id.'/markup')->assertStatus($catalog ? 200 : 403);
        $this->assertSame($catalog, $user->can('update', Block::query()->firstOrFail()));
        $this->assertSame($prices, $user->can('update', Unit::query()->firstOrFail()));
    }

    public function test_user_without_role_cannot_open_admin(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_edits_through_the_panel(): void
    {
        $this->actingAs($this->staff(StaffRole::Admin));

        $project = Project::query()->firstOrFail();
        Livewire::test(ManageProjects::class)->callTableAction('edit', $project, ['name' => ['ru' => 'Новое', 'uz' => 'Yangi', 'en' => 'New']])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Yangi', $project->fresh()->getTranslation('name', 'uz'));

        $unit = Unit::query()->firstOrFail();
        Livewire::test(ManageUnits::class)->callTableAction('edit', $unit, ['price' => '1234.56', 'currency' => 'USD'])->assertHasNoTableActionErrors();
        $this->assertSame([123456, Currency::USD], [$unit->fresh()->price, $unit->fresh()->currency]);

        $block = $project->blocks()->create(['name' => 'В']);
        Livewire::test(ManageBlocks::class)->callTableAction('generate', $block, ['currency' => 'UZS', 'ranges' => [
            ['from' => 1, 'to' => 2, 'floor_plan_id' => $project->floorPlans()->firstOrFail()->id, 'price_per_meter' => 100],
        ]])->assertHasNoTableActionErrors();
        $this->assertSame(16, $block->units()->count());
    }

    public function test_markup_page_saves_and_reports_errors(): void
    {
        $this->actingAs($this->staff(StaffRole::Editor));
        $plan = FloorPlan::query()->firstOrFail();
        $page = Livewire::test(MarkupFloorPlan::class, ['record' => $plan->id]);

        $geometry = $plan->geometry;
        $geometry['units'][0]['rooms'] = 2;
        $page->call('saveGeometry', $geometry, 0.01)->assertReturned(['ok' => true, 'message' => 'Сохранено']);
        $this->assertSame(2, $plan->fresh()->geometry['units'][0]['rooms']);

        $page->call('saveGeometry', ['outline' => [], 'units' => [], 'common' => []])->assertReturned(fn (array $result): bool => ! $result['ok']);
        $this->assertCount(8, $plan->fresh()->geometry['units']);
    }
}
