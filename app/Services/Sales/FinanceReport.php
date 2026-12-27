<?php

namespace App\Services\Sales;

use App\Enums\ContractStatus;
use App\Enums\Currency;
use App\Enums\DealStage;
use App\Enums\StaffRole;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\ScheduleItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Sums are kept per currency: soums and dollars are never added together. */
class FinanceReport
{
    private readonly string $start;

    private readonly string $end;

    public function __construct(CarbonImmutable $from, CarbonImmutable $to)
    {
        $this->start = $from->toDateString();
        $this->end = $to->addDay()->toDateString();
    }

    /** @return array{signed: int, units: int, area: float, sums: array<string, int>, terminated: int, terminated_sums: array<string, int>} */
    public function sales(): array
    {
        $signed = $this->signed()->with('deal.units')->get();
        $terminated = Contract::query()->where('status', ContractStatus::Terminated)
            ->where('closed_at', '>=', $this->start)->where('closed_at', '<', $this->end)->get();

        return [
            'signed' => $signed->count(), 'units' => $signed->sum(fn (Contract $contract): int => $contract->deal->units->count()),
            'area' => $signed->sum(fn (Contract $contract): float => $contract->deal->units->sum('area')),
            'sums' => $this->sums($signed, 'total'), 'terminated' => $terminated->count(), 'terminated_sums' => $this->sums($terminated, 'total'),
        ];
    }

    /** Net of refunds and reversals, in the currency that was actually paid. @return array{sums: array<string, int>, months: list<array{month: string, sums: array<string, int>}>} */
    public function receipts(): array
    {
        $payments = $this->payments()->get(['paid_on', 'amount', 'currency']);

        return [
            'sums' => $this->sums($payments, 'amount'),
            'months' => $payments->sortBy('paid_on')->groupBy(fn (Payment $payment): string => $payment->paid_on->format('m.Y'))
                ->map(fn (Collection $group, string $month): array => ['month' => $month, 'sums' => $this->sums($group, 'amount')])->values()->all(),
        ];
    }

    /** As of today, whatever the period. @return list<array{contract: Contract, overdue: int, days: int, balance: int}> */
    public function debts(): array
    {
        return Contract::query()->overdue()->withBalance()->with(['schedule', 'deal.client', 'deal.manager'])->get()
            ->map(function (Contract $contract): array {
                $first = collect($contract->statement())->firstWhere('state', 'overdue');

                return ['contract' => $contract, 'overdue' => $contract->overdue(), 'balance' => $contract->balance(),
                    'days' => (int) $first['item']->due_on->diffInDays(today())];
            })->sortByDesc('days')->values()->all();
    }

    /** What buyers should pay in the next 30 days, without what is already covered. @return array<string, int> */
    public function expected(): array
    {
        $sums = [];
        $limit = today()->addDays(30);
        $contracts = Contract::query()->where('status', ContractStatus::Signed)->withBalance()
            ->whereHas('schedule', fn ($query) => $query->where('due_on', '>=', today()->toDateString())->where('due_on', '<', today()->addDays(31)->toDateString()))
            ->with('schedule')->get();
        foreach ($contracts as $contract) {
            foreach ($contract->statement() as $row) {
                /** @var ScheduleItem $item */
                $item = $row['item'];
                if ($item->due_on->gte(today()) && $item->due_on->lte($limit)) {
                    $sums[$contract->currency->value] = ($sums[$contract->currency->value] ?? 0) + $item->amount - $row['covered'];
                }
            }
        }

        return $sums;
    }

    /** @return list<array{name: string, opened: int, lost: int, signed: int, sums: array<string, int>, receipts: array<string, int>}> */
    public function managers(): array
    {
        $opened = Deal::query()->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->get(['manager_id']);
        $lost = Deal::query()->where('stage', DealStage::Lost)->where('closed_at', '>=', $this->start)->where('closed_at', '<', $this->end)->get(['manager_id']);
        $signed = $this->signed()->with('deal')->get();
        $payments = $this->payments()->with('contract.deal')->get();

        return User::query()->orderBy('name')->get()->map(fn (User $user): array => [
            'name' => $user->name,
            'opened' => $opened->where('manager_id', $user->id)->count(),
            'lost' => $lost->where('manager_id', $user->id)->count(),
            'signed' => ($own = $signed->where('deal.manager_id', $user->id))->count(),
            'sums' => $this->sums($own, 'total'),
            'receipts' => $this->sums($payments->where('contract.deal.manager_id', $user->id), 'amount'),
        ] + ['manager' => $user->isStaff(StaffRole::Manager)])
            ->filter(fn (array $row): bool => $row['manager'] || $row['opened'] || $row['lost'] || $row['signed'] || $row['receipts'])->values()->all();
    }

    public function export(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $money = fn (array $sums): array => array_map(fn (Currency $currency): float => ($sums[$currency->value] ?? 0) / Currency::MINOR_UNITS, Currency::cases());
        $sales = $this->sales();
        $receipts = $this->receipts();
        $sheets = [
            'Продажи' => [['Показатель', 'Количество', 'Сумма, сум', 'Сумма, $'],
                ['Подписано договоров', $sales['signed'], ...$money($sales['sums'])], ['Продано помещений', $sales['units'], null, null],
                ['Продано, м²', $sales['area'], null, null], ['Расторгнуто договоров', $sales['terminated'], ...$money($sales['terminated_sums'])]],
            'Поступления' => [['Месяц', 'Сумма, сум', 'Сумма, $'], ...array_map(fn (array $row): array => [$row['month'], ...$money($row['sums'])], $receipts['months']),
                ['Итого', ...$money($receipts['sums'])]],
            'Долги на сегодня' => [['Договор', 'Клиент', 'Телефон', 'Менеджер', 'Дней', 'Просрочено', 'Остаток', 'Валюта'],
                ...array_map(fn (array $row): array => [$row['contract']->number, $row['contract']->deal->client->name, $row['contract']->deal->client->phone,
                    $row['contract']->deal->manager->name, $row['days'], $row['overdue'] / Currency::MINOR_UNITS, $row['balance'] / Currency::MINOR_UNITS, $row['contract']->currency->value], $this->debts())],
            'Менеджеры' => [['Менеджер', 'Новых сделок', 'Отменено', 'Договоров', 'Договоры, сум', 'Договоры, $', 'Поступило, сум', 'Поступило, $'],
                ...array_map(fn (array $row): array => [$row['name'], $row['opened'], $row['lost'], $row['signed'], ...$money($row['sums']), ...$money($row['receipts'])], $this->managers())],
        ];
        $first = true;
        foreach ($sheets as $name => $rows) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            $first = false;
            foreach ($rows as $row) {
                // Names come from the public form: text that starts with "=" must not become a formula.
                $writer->addRow(new Row(array_map(fn (mixed $value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value), $row)));
            }
        }
        $writer->close();
    }

    /** Contracts signed in the period, including those terminated later. */
    private function signed()
    {
        return Contract::query()->where('signed_at', '>=', $this->start)->where('signed_at', '<', $this->end);
    }

    private function payments()
    {
        return Payment::query()->where('paid_on', '>=', $this->start)->where('paid_on', '<', $this->end);
    }

    /** @return array<string, int> */
    private function sums(iterable $records, string $column): array
    {
        $sums = [];
        foreach ($records as $record) {
            $sums[$record->currency->value] = ($sums[$record->currency->value] ?? 0) + $record->{$column};
        }

        return array_filter($sums);
    }
}
