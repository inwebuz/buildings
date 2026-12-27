<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Unit;
use App\Services\Catalog\UnitSearch;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UnitSearchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private function search(array $query): Collection
    {
        return UnitSearch::fromQuery($query)->query()->get();
    }

    private function free(string $type = 'apartment'): Collection
    {
        return Unit::query()->with('floor')->where('type', $type)->where('status', UnitStatus::Free)->get();
    }

    private function assertSameUnits(Collection $expected, Collection $actual): void
    {
        $this->assertNotEmpty($expected);
        $this->assertSame($expected->pluck('id')->sort()->values()->all(), $actual->pluck('id')->sort()->values()->all());
    }

    public function test_filters_find_exactly_the_matching_free_units(): void
    {
        $free = $this->free();
        $limit = $free->sortBy('price')->values()[20]->price;

        $this->assertSameUnits($free, $this->search([]));
        $this->assertSameUnits($free->whereIn('rooms', [1, 3]), $this->search(['rooms' => ['1', '3']]));
        $this->assertSameUnits($free->where('rooms', 2), $this->search(['rooms' => '2']));
        $this->assertSameUnits($free->where('price', '<=', $limit), $this->search(['price_to' => (string) ($limit / 100 / 1_000_000)]));
        $this->assertSameUnits($free->whereBetween('area', [50, 60]), $this->search(['area_from' => '50', 'area_to' => '60']));
        $this->assertSameUnits($free->filter(fn (Unit $unit): bool => $unit->floor->number >= 3 && $unit->floor->number <= 5), $this->search(['floor_from' => '3', 'floor_to' => '5']));
        $this->assertSameUnits($this->free('shop'), $this->search(['type' => 'shop', 'rooms' => '2']));
        $this->assertSameUnits($free, $this->search(['project' => 'demo']));
        $this->assertCount(0, $this->search(['project' => 'other']));
    }

    public function test_last_room_button_means_this_many_or_more(): void
    {
        $unit = $this->free()->first();
        $unit->update(['rooms' => 6]);
        $this->assertSame([$unit->id], $this->search(['rooms' => '4'])->modelKeys());
        $this->assertCount(0, $this->search(['rooms' => '4', 'area_to' => '1']));
    }

    public function test_dollars_and_sums_are_not_mixed(): void
    {
        [$dollars, $unpriced] = $this->free()->take(2)->all();
        $dollars->update(['currency' => Currency::USD, 'price' => 4_500_000]);
        $unpriced->update(['price' => null]);

        $this->assertSame([$dollars->id], $this->search(['currency' => 'USD', 'price_to' => '45000'])->modelKeys());
        $this->assertCount(0, $this->search(['currency' => 'USD', 'price_to' => '44999']));
        $this->assertNotContains($dollars->id, $this->search(['price_to' => '100000'])->modelKeys());
        foreach (['price', '-price'] as $sort) {
            $this->assertSame([$dollars->id, $unpriced->id], $this->search(['sort' => $sort])->slice(-2)->pluck('id')->all());
        }
        $this->get('/catalog?currency=USD&price_to=45000')->assertOk()->assertSee('name="currency"', false)->assertSee('$45');
    }

    public function test_order_and_pages(): void
    {
        foreach (['price' => 'price', '-price' => 'price', 'area' => 'area', '-area' => 'area'] as $sort => $column) {
            $values = $this->search(['sort' => $sort])->pluck($column)->all();
            $sorted = $values;
            $sort[0] === '-' ? rsort($sorted) : sort($sorted);
            $this->assertSame($sorted, $values);
        }

        $found = collect();
        for ($page = 1; $page <= 3; $page++) {
            $found = $found->merge($this->get('/catalog?page='.$page)->assertOk()->viewData('units')->modelKeys());
        }
        $this->assertEqualsCanonicalizing($this->free()->modelKeys(), $found->all());
        $this->get('/catalog?rooms=2')->assertSee('rooms=2&amp;page=2', false);
    }

    #[TestWith(['type=castle&rooms[][x]=1&sort=drop&currency=EUR&price_to=abc&area_from[]=1&project[]=x'])]
    #[TestWith(['price_to=1e300&floor_from=99999999999999999999&area_to=-1e99&page=-5'])]
    #[TestWith(['price_to=NaN&floor_to=INF&rooms=99'])]
    public function test_broken_links_still_open(string $query): void
    {
        $this->get('/catalog?'.$query)->assertOk();
    }

    #[TestWith(['ru'])]
    #[TestWith(['uz'])]
    #[TestWith(['en'])]
    public function test_pages_open_in_every_language(string $locale): void
    {
        app()->setLocale($locale);
        $free = $this->free()->first();
        $taken = Unit::query()->where('status', UnitStatus::Processing)->firstOrFail();
        foreach (['/catalog', '/catalog?area_to=1', '/contacts', '/catalog/'.$free->id, '/catalog/'.$taken->id] as $path) {
            $response = $this->get($path)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/[>"]\s*(site|catalog)\.[a-z_.]+\s*[<"]/', $response->getContent());
        }
    }

    public function test_taken_unit_hides_price_and_buyer_and_offers_similar(): void
    {
        $client = Client::query()->whereHas('deals.units')->firstOrFail();
        $taken = $client->deals->flatMap->units->first();
        $taken->forceFill(['status' => UnitStatus::Processing, 'price' => 12_345_678_900])->save();

        $this->get('/catalog/'.$taken->id)->assertOk()
            ->assertSee('data-status="reserved"', false)->assertDontSee('processing')
            ->assertDontSee($taken->formattedPrice())->assertDontSee($client->name)->assertDontSee($client->phone)
            ->assertDontSee('name="unit_id" value="'.$taken->id.'"', false);

        $similar = UnitSearch::similar($taken);
        $this->assertNotEmpty($similar);
        $this->assertTrue($similar->every(fn (Unit $unit): bool => $unit->status === UnitStatus::Free && $unit->type === $taken->type && $unit->isNot($taken)));
    }

    public function test_free_unit_shows_price_and_sends_its_number_with_the_form(): void
    {
        $unit = $this->free()->first();
        $this->get('/catalog/'.$unit->id)->assertOk()->assertSee($unit->formattedPrice())->assertSee('name="unit_id" value="'.$unit->id.'"', false);
    }

    #[TestWith([0, 'Ничего не нашлось', 'Сейчас свободных квартир нет.'])]
    #[TestWith([1, 'Нашлось 1 помещение', 'Сейчас это 1 квартира.'])]
    #[TestWith([3, 'Нашлось 3 помещения', 'Сейчас это 3 квартиры.'])]
    #[TestWith([69, 'Нашлось 69 помещений', 'Сейчас это 69 квартир.'])]
    public function test_russian_numbers_have_the_right_endings(int $count, string $search, string $hero): void
    {
        $this->assertSame([$search, $hero], [trans_choice('site.search.count', $count), trans_choice('site.hero.count', $count)]);
    }

    public function test_hidden_project_is_not_reachable(): void
    {
        $id = $this->free()->first()->id;
        Project::query()->update(['is_published' => false]);
        $this->get('/catalog/'.$id)->assertNotFound();
        $this->assertCount(0, $this->search([]));
        $this->get('/catalog')->assertOk();
        $this->get('/contacts')->assertOk();
    }

    public function test_contacts_are_shown_only_when_filled_in(): void
    {
        config(['site.phone' => null, 'site.email' => null]);
        $this->get('/contacts')->assertOk()->assertDontSee('href="tel:', false);
        config(['site.phone' => '+998 71 200 00 00']);
        $this->get('/contacts')->assertSee('href="tel:+998712000000"', false);
    }
}
