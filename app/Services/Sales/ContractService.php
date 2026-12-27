<?php

namespace App\Services\Sales;

use App\Enums\ContractStatus;
use App\Enums\Currency;
use App\Enums\DealStage;
use App\Enums\StaffRole;
use App\Models\Activity;
use App\Models\Contract;
use App\Models\Deal;
use App\Models\ExchangeRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContractService
{
    public function __construct(private readonly DealService $deals, private readonly ContractDocumentService $documents) {}

    /**
     * Counts the contract without saving anything.
     *
     * @param  array{currency: Currency, date: string, adjustment: int, down_payment: ?int, months: int, first_due: string}  $terms
     * @return array{total: int, rate: ?ExchangeRate, down_payment: int, schedule: list<array{number: int, due_on: string, amount: int}>}
     */
    public function quote(Deal $deal, array $terms): array
    {
        if (! in_array($terms['currency']->value, config('sales.contract_currencies'), true)) {
            $this->fail('Эта валюта не разрешена для договоров.');
        }
        $date = CarbonImmutable::parse($terms['date']);
        $firstDue = CarbonImmutable::parse($terms['first_due']);
        if ($date->isAfter(today()) || $firstDue->isBefore($date)) {
            $this->fail('Дата договора не может быть в будущем, а первый платёж — раньше договора.');
        }
        if ($terms['adjustment'] <= -10000 || $terms['adjustment'] > 10000) {
            $this->fail('Проверьте скидку или наценку.');
        }

        $rate = null;
        $total = $deal->total();
        if ($deal->currency !== $terms['currency']) {
            $rate = ExchangeRate::forDate($date) ?? $this->fail('Нет курса доллара на '.$date->format('d.m.Y').'. Добавьте его в разделе «Курс доллара».');
            $total = $deal->currency->convert($total, $terms['currency'], $rate->usd);
        }
        $total = intdiv($total * (10000 + $terms['adjustment']) + 5000, 10000);
        $down = $terms['months'] === 0 ? $total : ($terms['down_payment'] ?? 0);

        return ['total' => $total, 'rate' => $rate, 'down_payment' => $down,
            'schedule' => PaymentScheduleBuilder::build($total, $down, $terms['months'], $firstDue)];
    }

    /** @param  array{currency: Currency, date: string, adjustment: int, down_payment: ?int, months: int, first_due: string, number?: ?string}  $terms */
    public function draft(User $user, Deal $deal, array $terms): Contract
    {
        $this->authorize($user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager) && $deal->isVisibleTo($user));
        $this->authorize($terms['adjustment'] === 0 || $this->isHead($user));

        return DB::transaction(function () use ($user, $deal, $terms): Contract {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->getKey());
            if ($deal->stage !== DealStage::Processing) {
                $this->fail('Договор составляют на этапе «Оформление». Сейчас: '.$deal->stage->getLabel().'.');
            }
            if ($deal->activeContract()->exists()) {
                $this->fail('У сделки уже есть договор. Сначала аннулируйте его.');
            }
            $client = $deal->client;
            if (blank($client->passport) || blank($client->address)) {
                $this->fail('Заполните паспорт и адрес прописки в карточке клиента.');
            }
            $number = trim($terms['number'] ?? '');
            if ($number !== '' && Contract::query()->where('number', $number)->exists()) {
                $this->fail('Договор с таким номером уже есть.');
            }

            $quote = $this->quote($deal, $terms);
            $contract = Contract::query()->create([
                'deal_id' => $deal->id, 'active_deal_id' => $deal->id, 'number' => $number ?: null,
                'date' => $terms['date'], 'status' => ContractStatus::Draft, 'currency' => $terms['currency'],
                'rate' => $quote['rate']?->usd, 'adjustment' => $terms['adjustment'], 'total' => $quote['total'],
                'down_payment' => $quote['down_payment'], 'months' => $terms['months'], 'user_id' => $user->id,
                'buyer' => $client->only(['name', 'phone', 'passport', 'pinfl', 'address']),
            ]);
            if ($number === '') {
                $contract->update(['number' => $contract->date->format('Y').'-'.$contract->id]);
            }
            $contract->schedule()->createMany($quote['schedule']);
            $contract->document()->create(['content' => base64_encode($this->documents->render($contract))]);
            $this->log($contract, 'contract_created', $user, $contract->title());

            return $contract;
        });
    }

    /** The moment of sale: the contract comes into force and the units become sold. */
    public function sign(User $user, Contract $contract): void
    {
        $this->authorize($this->isHead($user));
        DB::transaction(function () use ($user, $contract): void {
            $deal = Deal::query()->lockForUpdate()->findOrFail($contract->deal_id);
            $locked = $this->lock($contract, ContractStatus::Draft);
            $locked->update(['status' => ContractStatus::Signed, 'signed_at' => now()]);
            $this->deals->complete($user, $deal);
            $this->log($locked, 'contract_signed', $user, $locked->title());
        });
        $contract->refresh();
    }

    /** Drops an unsigned contract. The deal stays, so a corrected one can be made. */
    public function annul(User $user, Contract $contract, string $reason): void
    {
        $this->authorize($user->isStaff(StaffRole::Admin, StaffRole::SalesHead, StaffRole::Manager) && $contract->isVisibleTo($user));
        DB::transaction(function () use ($user, $contract, $reason): void {
            Deal::query()->lockForUpdate()->findOrFail($contract->deal_id);
            $locked = $this->lock($contract, ContractStatus::Draft);
            $locked->update(['status' => ContractStatus::Annulled, 'active_deal_id' => null, 'closed_at' => now(), 'close_reason' => $reason]);
            $this->log($locked, 'contract_annulled', $user, $reason);
        });
        $contract->refresh();
    }

    public function terminate(User $user, Contract $contract, string $reason): void
    {
        DB::transaction(function () use ($user, $contract, $reason): void {
            $deal = Deal::query()->lockForUpdate()->findOrFail($contract->deal_id);
            $locked = $this->lock($contract, ContractStatus::Signed);
            $this->deals->terminate($user, $deal, $reason);
            Activity::record($locked, 'terminated', $user, $reason);
        });
        $contract->refresh();
    }

    private function lock(Contract $contract, ContractStatus $expected): Contract
    {
        $locked = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());
        if ($locked->status !== $expected) {
            $this->fail($locked->title().': '.mb_strtolower($locked->status->getLabel()).'. Обновите страницу.');
        }

        return $locked;
    }

    private function log(Contract $contract, string $event, User $user, string $comment): void
    {
        Activity::record($contract, $event, $user, $comment);
        Activity::record($contract->deal, $event, $user, $comment);
    }

    private function isHead(User $user): bool
    {
        return $user->isStaff(StaffRole::Admin, StaffRole::SalesHead);
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('Недостаточно прав.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['contract' => $message]);
    }
}
