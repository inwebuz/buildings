<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Enums\LeadStatus;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Filament\Pages\Chessboard;
use App\Filament\Pages\PriceImport;
use App\Filament\Resources\Pages\ManageClients;
use App\Filament\Resources\Pages\ManageDeals;
use App\Filament\Resources\Pages\ManageLeads;
use App\Filament\Resources\Pages\ManageTasks;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\PriceChange;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Task;
use App\Models\Unit;
use App\Models\User;
use App\Services\Sales\ContractService;
use App\Services\Sales\DealService;
use App\Services\Sales\PriceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private DealService $deals;

    private User $manager;

    private User $other;

    private User $head;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->deals = app(DealService::class);
        $this->manager = $this->staff(StaffRole::Manager);
        $this->head = $this->staff(StaffRole::SalesHead);
        $this->other = User::factory()->create();
        $this->other->assignRole(StaffRole::Manager->value);
        $this->client = Client::query()->where('manager_id', $this->manager->id)->firstOrFail();
    }

    private function staff(StaffRole $role): User
    {
        return User::query()->where('email', $role->value.'@buildings.test')->firstOrFail();
    }

    private function freeUnits(int $count = 1): array
    {
        return Unit::query()->where('status', UnitStatus::Free)->limit($count)->pluck('id')->all();
    }

    private function book(array $units, ?User $user = null, int $days = 2): Deal
    {
        return $this->deals->open($user ?? $this->manager, $this->client, $units, now()->addDays($days));
    }

    private function assertRefused(callable $callback, string $exception = ValidationException::class): void
    {
        try {
            $callback();
        } catch (\Throwable $error) {
            $this->assertInstanceOf($exception, $error);

            return;
        }
        $this->fail('Exception expected');
    }

    public function test_deal_goes_from_booking_to_sale(): void
    {
        $ids = $this->freeUnits(2);
        $deal = $this->book($ids);
        $statuses = fn (): array => Unit::query()->whereKey($ids)->pluck('status')->unique()->all();
        $this->assertSame([UnitStatus::Reserved], $statuses());
        $this->assertSame((int) Unit::query()->whereKey($ids)->sum('price'), $deal->total());

        $this->assertRefused(fn () => $this->deals->complete($this->head, $deal));
        $this->deals->startPaperwork($this->manager, $deal);
        $this->assertSame([UnitStatus::Processing], $statuses());
        $this->assertRefused(fn () => $this->deals->complete($this->manager, $deal), AuthorizationException::class);
        $this->assertRefused(fn () => $this->deals->cancel($this->manager, $deal, 'нет'), AuthorizationException::class);

        $this->assertRefused(fn () => $this->deals->complete($this->head, $deal));
        $contracts = app(ContractService::class);
        $contracts->sign($this->head, $contracts->draft($this->manager, $deal, ['currency' => $deal->currency, 'date' => today()->toDateString(),
            'first_due' => today()->toDateString(), 'adjustment' => 0, 'months' => 0, 'down_payment' => null]));
        $this->assertSame([UnitStatus::Sold], $statuses());
        $this->assertRefused(fn () => $this->deals->cancel($this->head, $deal->fresh(), 'нет'));
        $this->assertSame(['contract_signed', 'won', 'contract_created', 'processing', 'deal_opened'], $deal->activities()->pluck('event')->all());
    }

    public function test_unit_cannot_be_booked_twice(): void
    {
        [$first, $second] = $this->freeUnits(2);
        $deal = $this->book([$first]);
        $this->assertRefused(fn () => $this->book([$second, $first]));
        $this->assertSame(UnitStatus::Free, Unit::query()->find($second)->status);

        // Even code that bypasses the service is stopped by the database.
        $this->assertRefused(fn () => Reservation::query()->create(['deal_id' => $deal->id, 'unit_id' => $first, 'active_unit_id' => $first]),
            UniqueConstraintViolationException::class);
    }

    public function test_cancelled_unit_can_be_booked_again(): void
    {
        $ids = $this->freeUnits();
        $deal = $this->book($ids);
        $this->deals->cancel($this->manager, $deal, 'Передумал');
        $this->assertSame([DealStage::Lost, 'Передумал'], [$deal->stage, $deal->lost_reason]);
        $this->assertSame(DealStage::Reserved, $this->book($ids)->stage);
    }

    public function test_overdue_booking_expires_but_paperwork_does_not(): void
    {
        [$first, $second] = $this->freeUnits(2);
        $overdue = $this->book([$first]);
        $safe = $this->book([$second]);
        $this->deals->startPaperwork($this->manager, $safe);

        $this->travel(3)->days();
        $this->assertRefused(fn () => $this->deals->extend($this->manager, $overdue, now()->addDay()));
        $this->artisan('reservations:expire')->assertSuccessful();
        $this->assertSame(DealStage::Lost, $overdue->fresh()->stage);
        $this->assertSame(UnitStatus::Free, Unit::query()->find($first)->status);
        $this->assertSame(UnitStatus::Processing, Unit::query()->find($second)->status);
        $this->assertSame(0, $this->deals->expireOverdue());
    }

    public function test_overdue_booking_does_not_block_next_buyer(): void
    {
        $ids = $this->freeUnits();
        $old = $this->book($ids);
        $this->travel(3)->days();
        $new = $this->book($ids);
        $this->assertSame([DealStage::Lost, DealStage::Reserved], [$old->fresh()->stage, $new->stage]);
    }

    public function test_deadline_limits_depend_on_role(): void
    {
        $ids = $this->freeUnits();
        $this->assertRefused(fn () => $this->book($ids, days: 30));
        $this->assertRefused(fn () => $this->book($ids, days: -1));
        $this->assertSame(DealStage::Reserved, $this->book($ids, $this->head, 30)->stage);
    }

    public function test_managers_do_not_touch_or_see_each_others_sales(): void
    {
        $deal = $this->book($this->freeUnits());
        $this->assertRefused(fn () => $this->deals->cancel($this->other, $deal, 'x'), AuthorizationException::class);
        $this->assertRefused(fn () => $this->book($this->freeUnits(), $this->other), AuthorizationException::class);
        $this->assertRefused(fn () => $this->book($this->freeUnits(), $this->staff(StaffRole::Accountant)), AuthorizationException::class);

        $this->actingAs($this->other);
        Livewire::test(ManageClients::class)->assertCanNotSeeTableRecords([$this->client]);
        Livewire::test(ManageDeals::class)->assertCanNotSeeTableRecords([$deal]);
        Livewire::test(Chessboard::class, ['blockId' => $deal->units->first()->block_id])
            ->call('choose', $deal->units->first()->id)->assertSee('Сделка № '.$deal->id)->assertDontSee($this->client->phone);
        $this->actingAs($this->head);
        Livewire::test(ManageDeals::class)->assertCanSeeTableRecords([$deal]);
    }

    public function test_editor_has_no_access_to_sales(): void
    {
        $this->actingAs($this->staff(StaffRole::Editor));
        foreach (['chessboard', 'clients', 'leads', 'deals', 'tasks', 'price-import'] as $page) {
            $this->get("/admin/$page")->assertForbidden();
        }
        // A new session per employee: Filament signs out when the user changes inside one session.
        $this->flushSession();
        $this->actingAs($this->manager)->get('/admin/price-import')->assertForbidden();
        foreach ([$this->manager, $this->staff(StaffRole::Accountant)] as $user) {
            $this->flushSession();
            foreach (['chessboard', 'clients', 'leads', 'deals', 'tasks'] as $page) {
                $this->actingAs($user)->get("/admin/$page")->assertOk();
            }
        }
    }

    public function test_client_documents_are_encrypted_and_phone_is_unique(): void
    {
        $this->actingAs($this->manager);
        $data = ['name' => 'Новый клиент', 'phone' => '90 123-45-67', 'passport' => 'AA1234567', 'pinfl' => '12345678901234'];
        Livewire::test(ManageClients::class)->callAction('create', $data)->assertHasNoActionErrors();
        $client = Client::query()->where('phone', '+998901234567')->firstOrFail();
        $this->assertSame([$this->manager->id, 'AA1234567'], [$client->manager_id, $client->passport]);
        $raw = (array) DB::table('clients')->find($client->id);
        $this->assertStringNotContainsString('AA1234567', $raw['passport']);
        $this->assertStringNotContainsString('12345678901234', $raw['pinfl']);

        $this->actingAs($this->other);
        Livewire::test(ManageClients::class)->callAction('create', ['name' => 'Двойник', 'phone' => '+998 (90) 1234567'])->assertHasActionErrors(['phone']);
        Livewire::test(ManageClients::class)->callAction('create', ['name' => 'Ошибка', 'phone' => '12345'])->assertHasActionErrors(['phone']);
    }

    public function test_lead_becomes_booking_on_the_board(): void
    {
        $unit = Unit::query()->where('status', UnitStatus::Free)->firstOrFail();
        $lead = Lead::query()->create(['name' => 'Заявка', 'phone' => '+998901112233', 'source' => 'site', 'unit_id' => $unit->id]);

        $this->actingAs($this->manager);
        Livewire::test(ManageLeads::class)->callTableAction('take', $lead)->callTableAction('book', $lead->fresh())->assertRedirect();
        $lead->refresh();
        $this->assertSame([$this->manager->id, LeadStatus::InProgress], [$lead->manager_id, $lead->status]);

        Livewire::withQueryParams(['lead' => $lead->id, 'block' => $unit->block_id, 'unit' => $unit->id])->test(Chessboard::class)
            ->assertSee('Заявка')->callAction('reserve', ['client_id' => $lead->client_id, 'until' => now()->addDay()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame(LeadStatus::Converted, $lead->fresh()->status);
        $this->assertSame($lead->id, $unit->fresh()->activeReservation->deal->lead_id);

        $this->actingAs($this->other);
        Livewire::test(ManageLeads::class)->assertCanNotSeeTableRecords([$lead]);
    }

    public function test_board_books_several_units_and_changes_availability(): void
    {
        [$first, $second] = $this->freeUnits(2);
        $block = Unit::query()->find($first)->block_id;
        $this->actingAs($this->head);
        Livewire::test(Chessboard::class, ['blockId' => $block])->call('toggleBasket', $first)->call('toggleBasket', $second)
            ->callAction('reserve', ['client_id' => $this->client->id, 'until' => now()->addDays(20)->toDateString()])->assertHasNoActionErrors()->assertSet('basket', []);
        $this->assertCount(2, Unit::query()->find($first)->activeReservation->deal->units);

        $unit = Unit::query()->where('status', UnitStatus::Free)->where('block_id', $block)->firstOrFail();
        Livewire::test(Chessboard::class, ['blockId' => $block])->call('choose', $unit->id)
            ->assertSee('Снять с продажи')->assertDontSee('Вернуть в продажу')->callAction('withdraw');
        $this->assertSame(UnitStatus::Unavailable, $unit->fresh()->status);
        Livewire::test(Chessboard::class, ['blockId' => $block])->call('choose', $unit->id)->callAction('returnToSale');
        $this->assertSame(UnitStatus::Free, $unit->fresh()->status);
    }

    public function test_deal_actions_work_from_the_table(): void
    {
        $deal = $this->book($this->freeUnits());
        $this->actingAs($this->manager);
        Livewire::test(ManageDeals::class)->callTableAction('extend', $deal, ['until' => now()->addDays(6)->toDateString()])->assertHasNoTableActionErrors()
            ->callTableAction('paperwork', $deal)->assertTableActionHidden('cancel', $deal->fresh())
            ->mountTableAction('view', $deal)->assertMountedActionModalSee('Бронь продлена');
        $this->actingAs($this->head);
        Livewire::test(ManageDeals::class)->callTableAction('cancel', $deal, ['reason' => 'Отказ']);
        $this->assertSame(DealStage::Lost, $deal->fresh()->stage);
    }

    public function test_tasks_belong_to_their_owner(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(ManageTasks::class)->callAction('create', ['title' => 'Позвонить', 'due_at' => now()->addHour(), 'client_id' => $this->client->id])->assertHasNoActionErrors();
        $task = Task::query()->firstOrFail();
        $this->assertSame($this->manager->id, $task->user_id);
        Livewire::test(ManageTasks::class)->callTableAction('done', $task);
        $this->assertNotNull($task->fresh()->done_at);
    }

    public function test_percent_change_is_exact_and_skips_booked_units(): void
    {
        [$free, $booked] = $this->freeUnits(2);
        Unit::query()->find($free)->update(['price' => 100_000_033]);
        $this->book([$booked]);
        $before = Unit::query()->find($booked)->price;
        $this->actingAs($this->head);

        $this->assertSame(1, app(PriceService::class)->changeByPercent([$free, $booked], 250, 1));
        $this->assertSame(102_500_000, Unit::query()->find($free)->price);
        $this->assertSame($before, Unit::query()->find($booked)->price);
        $change = PriceChange::query()->latest('id')->firstOrFail();
        $this->assertSame([100_000_033, 102_500_000, $this->head->id], [$change->old_price, $change->new_price, $change->user_id]);

        Livewire::test(Chessboard::class)->callAction('prices', ['percent' => '-1,5', 'type' => 'shop', 'round' => 100000])->assertHasNoActionErrors();
        $this->assertRefused(fn () => app(PriceService::class)->changeByPercent([$free], -10000, 1));
    }

    public function test_price_history_keeps_an_empty_old_price(): void
    {
        $unit = Unit::query()->firstOrFail();
        $unit->update(['price' => null]);
        $unit->update(['price' => 500]);
        $this->assertNull(PriceChange::query()->latest('id')->firstOrFail()->old_price);
    }

    public function test_excel_round_trip(): void
    {
        $project = Project::query()->firstOrFail();
        $service = app(PriceService::class);
        $source = tempnam(sys_get_temp_dir(), 'px');
        $service->export($project, $source);
        $same = $service->preview($project, $source);
        $this->assertSame([[], [], $project->units()->count()], [$same['changes'], $same['errors'], $same['unchanged']]);

        $reader = new Reader;
        $reader->open($source);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        $edits = ['Свободно' => 0, 'Продано' => 0];
        foreach ($rows as &$row) {
            if (isset($edits[$row[7]]) && $edits[$row[7]] < 2) {
                $row[5] = $edits[$row[7]] === 0 ? '1 234 567,5' : 'дорого';
                $edits[$row[7]]++;
            }
        }
        unset($row);
        $rows[] = ['Я', 'Квартира', '999', 1, 10, 5, 'UZS', ''];
        $edited = tempnam(sys_get_temp_dir(), 'px').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($edited);
        array_map(fn (array $values) => $writer->addRow(Row::fromValues($values)), $rows);
        $writer->close();

        $this->actingAs($this->head);
        $page = Livewire::test(PriceImport::class)->callAction('upload', ['project_id' => $project->id, 'file' => UploadedFile::fake()->createWithContent('p.xlsx', file_get_contents($edited))])
            ->assertHasNoActionErrors();
        $preview = $page->get('preview');
        $this->assertCount(1, $preview['changes']);
        $this->assertCount(4, $preview['errors']);
        $page->callAction('apply');
        $this->assertSame(123_456_750, Unit::query()->find($preview['changes'][0]['id'])->price);
        $this->assertRefused(fn () => $service->apply($project, $preview['changes']));

        file_put_contents($edited, 'not excel');
        $this->assertRefused(fn () => $service->preview($project, $edited));
    }
}
