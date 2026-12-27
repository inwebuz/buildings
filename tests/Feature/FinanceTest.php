<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\Currency;
use App\Enums\DealStage;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\UnitStatus;
use App\Filament\Pages\Reports;
use App\Filament\Resources\Pages\ListContracts;
use App\Filament\Resources\Pages\ManageDeals;
use App\Filament\Resources\Pages\ManageExchangeRates;
use App\Filament\Resources\Pages\ManagePayments;
use App\Filament\Resources\Pages\ViewContract;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\ExchangeRate;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Sales\ContractDocumentService;
use App\Services\Sales\ContractService;
use App\Services\Sales\DealService;
use App\Services\Sales\FinanceReport;
use App\Services\Sales\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;
use ZipArchive;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ContractService $contracts;

    private PaymentService $payments;

    private User $manager;

    private User $head;

    private User $accountant;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->contracts = app(ContractService::class);
        $this->payments = app(PaymentService::class);
        $this->manager = $this->staff(StaffRole::Manager);
        $this->head = $this->staff(StaffRole::SalesHead);
        $this->accountant = $this->staff(StaffRole::Accountant);
        $this->client = Client::query()->create(['name' => 'Покупатель <Тест> & Ко ${total}', 'phone' => '+998901112233', 'manager_id' => $this->manager->id,
            'passport' => 'AB7654321', 'address' => 'Ташкент, ул. Тестовая, 1']);
    }

    private function staff(StaffRole $role): User
    {
        return User::query()->where('email', $role->value.'@buildings.test')->firstOrFail();
    }

    private function deal(int $price = 100_000_000, Currency $currency = Currency::UZS, int $units = 1): Deal
    {
        $ids = Unit::query()->where('status', UnitStatus::Free)->limit($units)->pluck('id')->all();
        Unit::query()->whereKey($ids)->update(['price' => $price, 'currency' => $currency]);
        $deals = app(DealService::class);
        $deal = $deals->open($this->manager, $this->client, $ids, now()->addDays(2));
        $deals->startPaperwork($this->manager, $deal);

        return $deal;
    }

    private function terms(array $changes = []): array
    {
        return $changes + ['currency' => Currency::UZS, 'date' => today()->toDateString(), 'first_due' => today()->toDateString(),
            'adjustment' => 0, 'months' => 10, 'down_payment' => 30_000_000];
    }

    private function signed(?Deal $deal = null, array $terms = []): Contract
    {
        $contract = $this->contracts->draft($this->manager, $deal ?? $this->deal(), $this->terms($terms));
        $this->contracts->sign($this->head, $contract);

        return $contract;
    }

    private function pay(Contract $contract, int $amount, array $changes = []): Payment
    {
        return $this->payments->receive($this->accountant, $contract, $changes + ['amount' => $amount, 'currency' => Currency::UZS,
            'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Bank]);
    }

    private function assertRefused(callable $callback, string $exception = ValidationException::class): void
    {
        try {
            $callback();
        } catch (\Throwable $error) {
            $this->assertInstanceOf($exception, $error, $error->getMessage());

            return;
        }
        $this->fail('Exception expected');
    }

    public function test_contract_goes_from_draft_to_termination(): void
    {
        $deal = $this->deal();
        $unit = $deal->units->first();
        $contract = $this->contracts->draft($this->manager, $deal, $this->terms());
        $this->assertSame([100_000_000, 11, 100_000_000], [$contract->total, $contract->schedule->count(), (int) $contract->schedule->sum('amount')]);
        $this->assertSame(today()->format('Y').'-'.$contract->id, $contract->number);
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms()));
        $this->assertRefused(fn () => $this->pay($contract, 100));
        $this->assertRefused(fn () => $this->contracts->sign($this->manager, $contract), AuthorizationException::class);

        $this->contracts->sign($this->head, $contract);
        $this->assertSame([ContractStatus::Signed, DealStage::Won, UnitStatus::Sold], [$contract->status, $deal->fresh()->stage, $unit->fresh()->status]);
        $this->assertRefused(fn () => $this->contracts->annul($this->head, $contract, 'x'));
        $this->assertRefused(fn () => $this->contracts->sign($this->head, $contract));
        $this->assertRefused(fn () => $this->contracts->terminate($this->manager, $contract, 'x'), AuthorizationException::class);
        $this->assertSame(ContractStatus::Signed, $contract->fresh()->status);

        $this->contracts->terminate($this->head, $contract, 'Отказ покупателя');
        $this->assertSame([ContractStatus::Terminated, null, DealStage::Lost, UnitStatus::Free],
            [$contract->status, $contract->active_deal_id, $deal->fresh()->stage, $unit->fresh()->status]);
        // The unit can be sold again.
        app(DealService::class)->open($this->manager, $this->client, [$unit->id], now()->addDay());
    }

    public function test_draft_is_replaced_and_dropped_with_the_deal(): void
    {
        $deal = $this->deal();
        $first = $this->contracts->draft($this->manager, $deal, $this->terms(['number' => 'А-1']));
        $this->contracts->annul($this->manager, $first, 'Ошибка');
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms(['number' => 'А-1'])));
        $second = $this->contracts->draft($this->manager, $deal, $this->terms(['number' => 'А-2']));
        app(DealService::class)->cancel($this->head, $deal, 'Передумал');
        $this->assertSame([ContractStatus::Annulled, ContractStatus::Annulled], [$first->fresh()->status, $second->fresh()->status]);
    }

    public function test_contract_needs_buyer_documents_and_honest_terms(): void
    {
        $deal = $this->deal();
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms(['date' => today()->addDay()->toDateString()])));
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms(['first_due' => today()->subDay()->toDateString()])));
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms(['currency' => Currency::USD])));
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms(['adjustment' => -500])), AuthorizationException::class);
        $this->assertSame(95_000_000, $this->contracts->quote($deal, $this->terms(['adjustment' => -500]))['total']);
        $this->client->update(['passport' => null]);
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $deal, $this->terms()));
        $this->assertSame(0, $deal->contracts()->count());
    }

    public function test_payments_cover_the_schedule_and_cannot_exceed_the_total(): void
    {
        $contract = $this->signed();
        $this->pay($contract, 33_000_000);
        $states = array_column($contract->fresh()->statement(), 'state');
        $this->assertSame(['paid', 'partial', 'waiting'], array_slice($states, 0, 3));
        $this->assertSame(67_000_000, $contract->balance());
        $this->assertRefused(fn () => $this->pay($contract, 67_000_001));
        $this->assertRefused(fn () => $this->pay($contract, 0));
        $this->assertRefused(fn () => $this->pay($contract, 100, ['paid_on' => today()->addDay()->toDateString()]));
        foreach ([$this->manager, $this->head] as $user) {
            $this->assertRefused(fn () => $this->payments->receive($user, $contract, ['amount' => 100, 'currency' => Currency::UZS,
                'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash]), AuthorizationException::class);
        }
        $this->pay($contract, 67_000_000);
        $this->assertSame(0, $contract->balance());
    }

    public function test_payment_is_reversed_once_and_never_edited(): void
    {
        $contract = $this->signed();
        $payment = $this->pay($contract, 30_000_000);
        $reversal = $this->payments->reverse($this->accountant, $payment, 'Не тот договор');
        $this->assertSame([-30_000_000, 0], [$reversal->contract_amount, $contract->paid()]);
        $this->assertRefused(fn () => $this->payments->reverse($this->accountant, $payment, 'ещё раз'));
        $this->assertRefused(fn () => $this->payments->reverse($this->accountant, $reversal, 'сторно сторно'));
        $this->assertRefused(fn () => $payment->update(['amount' => 1]), LogicException::class);
        $this->assertRefused(fn () => $payment->delete(), LogicException::class);
        $this->assertRefused(fn () => Payment::query()->create([...$reversal->only(['contract_id', 'kind', 'paid_on', 'amount', 'currency', 'contract_amount', 'method', 'reverses_id', 'user_id'])]),
            UniqueConstraintViolationException::class);
    }

    public function test_money_is_returned_after_termination(): void
    {
        $contract = $this->signed();
        $payment = $this->pay($contract, 30_000_000);
        $data = ['amount' => 20_000_000, 'currency' => Currency::UZS, 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Bank];
        $this->assertRefused(fn () => $this->payments->refund($this->accountant, $contract, $data));
        $this->contracts->terminate($this->head, $contract, 'Отказ');
        $this->assertRefused(fn () => $this->pay($contract, 100));
        $refund = $this->payments->refund($this->accountant, $contract, $data);
        $this->assertSame([-20_000_000, 10_000_000], [$refund->amount, $contract->paid()]);
        $this->assertRefused(fn () => $this->payments->refund($this->accountant, $contract, $data));
        $this->assertRefused(fn () => $this->payments->reverse($this->accountant, $payment, 'x'));
        $this->payments->reverse($this->accountant, $refund, 'Деньги вернулись');
        $this->assertSame(30_000_000, $contract->paid());
    }

    public function test_overdue_starts_the_day_after_the_due_date(): void
    {
        $contract = $this->signed();
        $late = fn (): bool => Contract::query()->overdue()->whereKey($contract->id)->exists();
        $this->assertSame([0, false], [$contract->overdue(), $late()]);
        $this->travel(1)->days();
        $this->assertSame([30_000_000, true], [$contract->overdue(), $late()]);
        $this->assertSame(30_000_000, Contract::query()->withBalance()->find($contract->id)->overdue());
        $this->pay($contract, 10_000_000);
        $this->assertSame(20_000_000, $contract->overdue());
        $debt = collect((new FinanceReport(CarbonImmutable::today(), CarbonImmutable::today()))->debts())->first(fn (array $row): bool => $row['contract']->is($contract));
        $this->assertSame([1, 20_000_000, 90_000_000], [$debt['days'], $debt['overdue'], $debt['balance']]);
        $this->contracts->terminate($this->head, $contract, 'x');
        $this->assertSame([0, false], [$contract->overdue(), $late()]);
    }

    public function test_dollar_price_and_dollar_payment_use_the_rate_of_the_day(): void
    {
        ExchangeRate::query()->create(['date' => today()->subDays(3), 'usd' => 1_200_000, 'source' => 'cbu']);
        config(['sales.payment_currencies' => ['UZS', 'USD']]);
        $contract = $this->signed($this->deal(50_000_00, Currency::USD), ['months' => 0]);
        $this->assertSame([600_000_000_00, 1_200_000, Currency::UZS], [$contract->total, $contract->rate, $contract->currency]);

        ExchangeRate::query()->create(['date' => today(), 'usd' => 1_300_000, 'source' => 'manual']);
        $payment = $this->pay($contract, 1_000_00, ['currency' => Currency::USD]);
        $this->assertSame([13_000_000_00, 1_300_000, 1_000_00], [$payment->contract_amount, $payment->rate, $payment->amount]);
        $this->assertSame(1_200_000, $contract->fresh()->rate);
        // 587 000 000 soums are $45 153.846…: the gap below one cent is closed.
        $this->pay($contract, 45_153_85, ['currency' => Currency::USD]);
        $this->assertSame(0, $contract->balance());

        config(['sales.payment_currencies' => ['UZS']]);
        $this->assertRefused(fn () => $this->pay($this->signed(), 100, ['currency' => Currency::USD]));
    }

    public function test_old_rate_is_not_used(): void
    {
        ExchangeRate::query()->create(['date' => today()->subDays(11), 'usd' => 1_200_000, 'source' => 'cbu']);
        $this->assertRefused(fn () => $this->contracts->draft($this->manager, $this->deal(50_000_00, Currency::USD), $this->terms()));
    }

    public function test_rate_is_loaded_from_the_central_bank(): void
    {
        $row = ['Ccy' => 'USD', 'Nominal' => '1', 'Rate' => '12186.46', 'Date' => today()->format('d.m.Y')];
        Http::fakeSequence()->push([$row])->push([['Rate' => '99999.00'] + $row])->push([['Ccy' => 'EUR'] + $row])->push([['Rate' => '1.21'] + $row])->push('oops')->whenEmpty(Http::response('', 500));
        $this->artisan('rates:fetch')->assertSuccessful();
        $this->artisan('rates:fetch')->assertSuccessful();
        $this->assertSame([1, 1_218_646], [ExchangeRate::query()->count(), ExchangeRate::forDate(today())->usd]);
        for ($i = 0; $i < 4; $i++) {
            $this->artisan('rates:fetch')->assertFailed();
        }
    }

    private function documentXml(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dx');
        file_put_contents($path, $content);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }

    public function test_word_document_is_complete_valid_and_encrypted(): void
    {
        $contract = $this->contracts->draft($this->manager, $this->deal(33_333_333, units: 3), $this->terms(['months' => 5]));
        $xml = $this->documentXml(base64_decode($contract->document->content));
        $this->assertNotFalse(simplexml_load_string($xml));
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);
        $this->assertStringNotContainsString('${', $text);
        foreach ([$contract->number, 'AB7654321', 'Покупатель <Тест> & Ко $ (total)', $contract->money(99_999_999), 'девятьсот девяносто девять тысяч девятьсот девяносто девять сум 99 тийин'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        foreach ($contract->schedule as $item) {
            $this->assertStringContainsString($item->due_on->format('d.m.Y'), $text);
        }
        foreach ([DB::table('contracts')->find($contract->id)->buyer, DB::table('contract_documents')->where('contract_id', $contract->id)->value('content')] as $raw) {
            $this->assertStringNotContainsString('AB7654321', $raw);
            $this->assertStringNotContainsString('UEsD', $raw);
        }
        // The contract keeps the buyer as he was on that day.
        $this->client->update(['passport' => 'CC0000000']);
        $this->assertSame('AB7654321', $contract->fresh()->buyer['passport']);
    }

    public function test_template_is_checked_before_it_replaces_the_old_one(): void
    {
        $service = app(ContractDocumentService::class);
        $sample = resource_path('contracts/sample.docx');
        $edit = function (string $search, string $replace) use ($sample): string {
            $path = tempnam(sys_get_temp_dir(), 'tpl').'.docx';
            copy($sample, $path);
            $zip = new ZipArchive;
            $zip->open($path);
            $zip->addFromString('word/document.xml', str_replace($search, $replace, $zip->getFromName('word/document.xml')));
            $zip->close();

            return $path;
        };
        $this->assertRefused(fn () => $service->replaceTemplate($edit('${buyer_name}', '${buyer_nam}')));
        $this->assertRefused(fn () => $service->replaceTemplate($edit('${pay_no}', '')));
        $this->assertRefused(fn () => $service->replaceTemplate(base_path('composer.json')));
        $this->assertFalse($service->isCustom());

        $this->actingAs($this->head);
        $file = UploadedFile::fake()->createWithContent('t.docx', file_get_contents($edit('ДОГОВОР №', 'НАШ ДОГОВОР №')));
        Livewire::test(ListContracts::class)->callAction('uploadTemplate', ['file' => $file])->assertHasNoActionErrors();
        $this->assertTrue($service->isCustom());
        $contract = $this->contracts->draft($this->manager, $this->deal(), $this->terms());
        $this->assertStringContainsString('НАШ ДОГОВОР', $this->documentXml(base64_decode($contract->document->content)));
    }

    public function test_whole_path_in_the_admin_panel(): void
    {
        $deal = $this->deal();
        $this->actingAs($this->manager);
        Livewire::test(ManageDeals::class)->callTableAction('contract', $deal, ['months' => 10, 'down_payment' => '300 000', 'date' => today()->toDateString(), 'first_due' => today()->toDateString(), 'currency' => 'UZS'])
            ->assertHasNoTableActionErrors()->assertRedirect();
        $contract = $deal->contracts()->firstOrFail();
        $this->assertSame([30_000_000, 100_000_000], [$contract->down_payment, $contract->total]);
        $page = fn () => Livewire::test(ViewContract::class, ['record' => $contract->id]);
        $page()->assertSee($contract->number)->assertActionHidden('sign')->assertActionHidden('payment')->assertActionVisible('annul')
            ->callAction('download')->assertFileDownloaded('dogovor-'.$contract->number.'.docx');

        $this->actingAs($this->head);
        $page()->callAction('sign')->assertActionHidden('payment')->assertActionVisible('terminate');
        $this->actingAs($this->accountant);
        $page()->assertActionHidden('terminate')->callAction('payment', ['amount' => '300 000', 'currency' => 'UZS', 'paid_on' => today()->toDateString(), 'method' => 'cash', 'document' => '17'])
            ->assertHasNoActionErrors()->assertSee('№ 17');
        $payment = $contract->payments()->firstOrFail();
        $page()->callAction('payment', ['amount' => 'много'])->assertHasActionErrors(['amount']);
        $page()->callAction('reverse', ['reason' => 'Ошибка'], ['payment' => $payment->id])->assertSee('Сторнирована');
        $this->assertSame(0, $contract->paid());
        Livewire::test(ManagePayments::class)->assertCanSeeTableRecords($contract->payments()->get());
        Livewire::test(ManageExchangeRates::class)->callAction('set', ['date' => today()->toDateString(), 'usd' => '12 500,5'])->assertHasNoActionErrors();
        $this->assertSame(1_250_050, ExchangeRate::forDate(today())->usd);
    }

    public function test_access_to_money_depends_on_role(): void
    {
        $contract = $this->signed();
        $other = User::factory()->create();
        $other->assignRole(StaffRole::Manager->value);
        $pages = ['contracts', 'payments', 'exchange-rates', 'reports', 'contracts/'.$contract->id];
        $expected = [
            [$this->staff(StaffRole::Editor), [403, 403, 403, 403, 404]],
            [$this->manager, [200, 200, 200, 403, 200]],
            [$other, [200, 200, 200, 403, 404]],
            [$this->accountant, [200, 200, 200, 200, 200]],
            [$this->head, [200, 200, 200, 200, 200]],
        ];
        foreach ($expected as [$user, $statuses]) {
            $this->flushSession();
            $this->assertSame($statuses, array_map(fn (string $page): int => $this->actingAs($user)->get("/admin/$page")->status(), $pages), $user->name);
        }
        $this->actingAs($other);
        Livewire::test(ListContracts::class)->assertCanNotSeeTableRecords([$contract])->assertActionHidden('uploadTemplate');
    }

    public function test_reports_count_only_the_period_and_never_mix_currencies(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-05-31 15:00'));
        config(['sales.contract_currencies' => ['UZS', 'USD'], 'sales.payment_currencies' => ['UZS', 'USD']]);
        $soum = $this->signed();
        $dollar = $this->signed($this->deal(50_000_00, Currency::USD), ['currency' => Currency::USD, 'months' => 0]);
        $payment = $this->pay($soum, 30_000_000);
        $this->pay($dollar, 1_000_00, ['currency' => Currency::USD]);
        $this->travelTo(CarbonImmutable::parse('2030-06-02 15:00'));
        $this->payments->reverse($this->accountant, $payment, 'Ошибка');

        $may = new FinanceReport(CarbonImmutable::parse('2030-05-01'), CarbonImmutable::parse('2030-05-31'));
        $this->assertSame([2, ['UZS' => 100_000_000, 'USD' => 50_000_00]], [$may->sales()['signed'], $may->sales()['sums']]);
        $this->assertSame(['UZS' => 30_000_000, 'USD' => 1_000_00], $may->receipts()['sums']);
        $row = collect($may->managers())->firstWhere('name', $this->manager->name);
        $this->assertSame([2, 2, ['UZS' => 30_000_000, 'USD' => 1_000_00]], [$row['opened'], $row['signed'], $row['receipts']]);

        // A reversal belongs to the day it was made: a closed month does not change.
        $june = new FinanceReport(CarbonImmutable::parse('2030-06-01'), CarbonImmutable::parse('2030-06-30'));
        $this->assertSame([0, ['UZS' => -30_000_000]], [$june->sales()['signed'], $june->receipts()['sums']]);

        $this->client->update(['name' => '=1+1']);
        $path = tempnam(sys_get_temp_dir(), 'rp');
        $june->export($path);
        $zip = new ZipArchive;
        $zip->open($path);
        $debts = $zip->getFromName('xl/worksheets/sheet3.xml');
        $this->assertStringContainsString('=1+1', $debts.$zip->getFromName('xl/sharedStrings.xml'));
        $this->assertStringNotContainsString('<f>', $debts);
        $zip->close();

        $this->actingAs($this->accountant);
        Livewire::withQueryParams(['from' => '2030-05-01', 'to' => '2030-05-31'])->test(Reports::class)->assertSee('05.2030')->assertSee($soum->number)
            ->callAction('export')->assertFileDownloaded('report-2030-05-01-2030-05-31.xlsx');
        Livewire::withQueryParams(['from' => "2030-99-99' or 1", 'to' => 'x'])->test(Reports::class)->assertOk();
    }
}
