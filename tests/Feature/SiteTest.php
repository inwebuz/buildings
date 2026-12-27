<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\UnitStatus;
use App\Models\Client;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Services\Catalog\Availability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    #[TestWith(['ru'])]
    #[TestWith(['uz'])]
    #[TestWith(['en'])]
    public function test_pages_open_in_every_language_with_the_same_text_keys(string $locale): void
    {
        $keys = fn (string $code): array => array_keys(Arr::dot(require lang_path($code.'/site.php')));
        $this->assertSame($keys('ru'), $keys($locale));

        app()->setLocale($locale);
        foreach (['/', '/projects/demo'] as $path) {
            $response = $this->get($path)->assertOk()->assertSee('lang="'.$locale.'"', false);
            $this->assertDoesNotMatchRegularExpression('/>\s*(site|catalog)\.[a-z_.]+\s*</', $response->getContent());
        }
    }

    public function test_room_list_counts_only_free_apartments(): void
    {
        $project = Project::query()->firstOrFail();
        $service = app(Availability::class);
        $free = Unit::query()->where('type', 'apartment')->where('status', UnitStatus::Free)->count();

        $units = $service->apartments($project->load('blocks.floors'));
        $this->assertCount($free, $units);
        $this->assertSame($free, $service->rooms($units)->sum('count'));
        $this->assertSame($free, $service->layouts($units)->sum('count'));
    }

    public function test_pages_do_not_show_buyers(): void
    {
        $client = Client::query()->firstOrFail();
        foreach (['/', '/projects/demo', '/projects/demo/units'] as $url) {
            $this->get($url)->assertOk()->assertDontSee($client->name)->assertDontSee($client->phone);
        }
    }

    public function test_request_reaches_the_crm_once(): void
    {
        $unit = Unit::query()->where('status', UnitStatus::Free)->firstOrFail();
        $data = ['name' => 'Покупатель', 'phone' => '90 123 45 67', 'unit_id' => $unit->id, 'status' => 'lost', 'manager_id' => User::query()->value('id')];

        $this->postJson('/leads', $data)->assertCreated();
        $this->postJson('/leads', $data)->assertCreated();

        $lead = Lead::query()->where('source', LeadSource::Site)->where('phone', '+998901234567')->sole();
        $this->assertSame([$unit->id, $unit->block->project_id, 'ru', 'new', null], [$lead->unit_id, $lead->project_id, $lead->locale, $lead->status->value, $lead->manager_id]);
    }

    public function test_bad_requests_are_not_saved(): void
    {
        $before = Lead::query()->count();
        $this->postJson('/leads', ['name' => '', 'phone' => '123'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
        $this->postJson('/leads', ['name' => 'Bot', 'phone' => '+998901112233', 'website' => 'http://spam'])->assertCreated();
        $this->assertSame($before, Lead::query()->count());
    }

    public function test_unit_of_a_hidden_project_is_not_attached(): void
    {
        $unit = Unit::query()->firstOrFail();
        Project::query()->update(['is_published' => false]);
        $this->postJson('/leads', ['name' => 'Покупатель', 'phone' => '+998901112244', 'unit_id' => $unit->id])->assertCreated();
        $this->assertNull(Lead::query()->where('phone', '+998901112244')->sole()->unit_id);
        $this->get('/')->assertOk();
    }

    public function test_form_works_without_javascript(): void
    {
        $this->from('/projects/demo')->post('/leads', ['name' => 'Покупатель', 'phone' => '+998901112255'])
            ->assertRedirect('/projects/demo#lead')->assertSessionHas('lead_sent');
    }

    public function test_unit_page_shows_rooms_and_the_building_gets_only_windows(): void
    {
        $unit = Unit::query()->where(['type' => 'apartment', 'plan_code' => '1C'])->firstOrFail();
        $this->get("/catalog/$unit->id")->assertOk()->assertSee('data-apartment', false)->assertSee('Гардеробная')->assertSee('13,53');
        $shop = Unit::query()->where('type', 'shop')->firstOrFail();
        $this->get("/catalog/$shop->id")->assertOk()->assertDontSee('data-apartment', false);

        $shapes = collect($this->getJson('/projects/demo/scene')->assertOk()->json('plans'))->flatMap(fn (array $plan): array => $plan['units'])->keyBy('code');
        $this->assertArrayNotHasKey('layout', $shapes['1C']);
        $this->assertCount(3, $shapes['1C']['windows']);
        $this->assertNull($shapes['M1']['windows']);
    }

    public function test_rooms_fill_every_demo_apartment(): void
    {
        $service = app(Availability::class);
        foreach (Unit::query()->with('floor.plan')->where('type', 'apartment')->get()->unique('plan_code') as $unit) {
            $this->assertEqualsWithDelta($unit->area, collect($service->shape($unit)['rooms'])->sum('area'), 0.05, $unit->plan_code);
        }
    }

    public function test_search_engines_get_one_address_per_page(): void
    {
        $free = Unit::query()->where('status', UnitStatus::Free)->firstOrFail();
        $sold = Unit::query()->where('status', UnitStatus::Sold)->firstOrFail();
        $canonical = fn (string $path): string => '<link rel="canonical" href="'.url($path).'">';

        $this->get("/projects/demo/blocks/$free->block_id")->assertSee($canonical('/projects/demo'), false);
        $this->get('/catalog?page=2')->assertSee($canonical('/catalog?page=2'), false)->assertDontSee('noindex');
        $this->get('/catalog?rooms=2')->assertSee('noindex')->assertDontSee('rel="canonical"', false);
        $this->get("/catalog/$free->id")->assertSee($canonical("/catalog/$free->id"), false)->assertSee('"@type":"Offer"', false);
        $this->get("/catalog/$sold->id")->assertOk()->assertSee('noindex')->assertDontSee('"@type":"Offer"', false);
    }

    public function test_sitemap_lists_free_units_of_published_projects(): void
    {
        $sold = Unit::query()->where('status', UnitStatus::Sold)->firstOrFail();
        $count = Unit::query()->where('status', UnitStatus::Free)->count();
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->assertDontSee("/catalog/$sold->id<", false)->getContent());
        $this->assertCount(($count + 4) * 3, $xml->url);

        Project::query()->update(['is_published' => false]);
        $this->assertCount(9, simplexml_load_string($this->get('/sitemap.xml')->getContent())->url);
    }

    public function test_project_text_cannot_break_out_of_structured_data(): void
    {
        Project::query()->firstOrFail()->update(['description' => ['ru' => '</script><script>alert(1)</script>']]);
        $this->get('/projects/demo')->assertOk()->assertDontSee('<script>alert(1)', false);
    }
}
