<?php

namespace App\Services\Sales;

use App\Enums\ContractStatus;
use App\Enums\Currency;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Models\Activity;
use App\Models\Contract;
use App\Models\ExchangeRate;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The contract row is locked for every entry, so two cashiers cannot overpay it together. */
class PaymentService
{
    /** @param  array{amount: int, currency: Currency, paid_on: string, method: PaymentMethod, document?: ?string, comment?: ?string}  $data */
    public function receive(User $user, Contract $contract, array $data): Payment
    {
        return $this->entry($user, $contract, PaymentKind::Payment, $data);
    }

    /** Returns money after a termination. */
    public function refund(User $user, Contract $contract, array $data): Payment
    {
        return $this->entry($user, $contract, PaymentKind::Refund, $data);
    }

    /** The mistake and its correction both stay in the books. The correction carries today's date. */
    public function reverse(User $user, Payment $payment, string $reason): Payment
    {
        $this->authorize($user);

        return DB::transaction(function () use ($user, $payment, $reason): Payment {
            $contract = Contract::query()->lockForUpdate()->findOrFail($payment->contract_id);
            $payment = Payment::query()->findOrFail($payment->getKey());
            if ($payment->kind === PaymentKind::Reversal || $payment->reversal()->exists()) {
                $this->fail('Эта запись уже сторнирована.');
            }
            if ($contract->paid() - $payment->contract_amount < 0) {
                $this->fail('Сначала сторнируйте возврат: иначе возвращено будет больше, чем получено.');
            }
            if ($contract->paid() - $payment->contract_amount > $contract->total) {
                $this->fail('После сторно оплат станет больше суммы договора.');
            }
            $reversal = $contract->payments()->create([
                ...$payment->only(['currency', 'rate', 'method', 'document']),
                'kind' => PaymentKind::Reversal, 'paid_on' => today(), 'amount' => -$payment->amount,
                'contract_amount' => -$payment->contract_amount, 'comment' => $reason,
                'reverses_id' => $payment->id, 'user_id' => $user->id,
            ]);
            $this->log($reversal, $user, $contract);

            return $reversal;
        });
    }

    private function entry(User $user, Contract $contract, PaymentKind $kind, array $data): Payment
    {
        $this->authorize($user);
        $refund = $kind === PaymentKind::Refund;

        return DB::transaction(function () use ($user, $contract, $kind, $data, $refund): Payment {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());
            if ($contract->status !== ($refund ? ContractStatus::Terminated : ContractStatus::Signed)) {
                $this->fail($refund ? 'Возврат возможен только по расторгнутому договору.' : 'Оплату принимают по подписанному договору.');
            }
            $date = CarbonImmutable::parse($data['paid_on']);
            if ($data['amount'] <= 0 || $date->isAfter(today())) {
                $this->fail('Сумма должна быть больше нуля, а дата — не в будущем.');
            }
            // The contract currency is always accepted, whatever the settings say.
            if ($data['currency'] !== $contract->currency && ! in_array($data['currency']->value, config('sales.payment_currencies'), true)) {
                $this->fail('Оплата в этой валюте не разрешена.');
            }

            $limit = $refund ? $contract->paid() : $contract->balance();
            $rate = null;
            $amount = $data['amount'];
            if ($data['currency'] !== $contract->currency) {
                $rate = (ExchangeRate::forDate($date) ?? $this->fail('Нет курса доллара на '.$date->format('d.m.Y').'.'))->usd;
                $amount = $data['currency']->convert($data['amount'], $contract->currency, $rate);
                // Converted money rarely hits the balance exactly: a gap below one cent or tiyin of the payment is closed.
                if (abs($amount - $limit) <= max(1, $data['currency']->convert(1, $contract->currency, $rate))) {
                    $amount = $limit;
                }
            }
            if ($amount <= 0 || $amount > $limit) {
                $this->fail(($refund ? 'Можно вернуть не больше ' : 'Остаток по договору: ').$contract->money($limit).'.');
            }

            $sign = $refund ? -1 : 1;
            $payment = $contract->payments()->create([
                'kind' => $kind, 'paid_on' => $date, 'amount' => $sign * $data['amount'], 'currency' => $data['currency'],
                'rate' => $rate, 'contract_amount' => $sign * $amount, 'method' => $data['method'],
                'document' => $data['document'] ?? null, 'comment' => $data['comment'] ?? null, 'user_id' => $user->id,
            ]);
            $this->log($payment, $user, $contract);

            return $payment;
        });
    }

    private function log(Payment $payment, User $user, Contract $contract): void
    {
        Activity::record($contract, $payment->kind->value, $user, $payment->currency->format($payment->amount).($payment->comment ? '. '.$payment->comment : ''));
    }

    private function authorize(User $user): void
    {
        if (! $user->isStaff(StaffRole::Admin, StaffRole::Accountant)) {
            throw new AuthorizationException('Оплаты ведёт бухгалтер.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
