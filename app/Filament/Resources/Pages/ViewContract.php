<?php

namespace App\Filament\Resources\Pages;

use App\Enums\ContractStatus;
use App\Enums\PaymentKind;
use App\Filament\Concerns\ReportsErrors;
use App\Filament\PaymentForm;
use App\Filament\Resources\ContractResource;
use App\Models\Contract;
use App\Models\Payment;
use App\Services\Sales\ContractService;
use App\Services\Sales\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** Contract terms, schedule, payments and everything that can be done with them. */
class ViewContract extends ViewRecord
{
    use ReportsErrors;

    protected static string $resource = ContractResource::class;

    protected string $view = 'filament.contract';

    public function getTitle(): string
    {
        return $this->contract()->title();
    }

    private function contract(): Contract
    {
        /** @var Contract */
        return $this->getRecord();
    }

    protected function getViewData(): array
    {
        $contract = $this->contract()->load(['deal.client', 'deal.manager', 'deal.units.block', 'schedule', 'activities.user',
            'payments.user', 'payments.reversal', 'payments.reverses']);

        return ['contract' => $contract, 'statement' => $contract->statement(), 'paid' => $contract->paid(), 'overdue' => $contract->overdue()];
    }

    protected function getHeaderActions(): array
    {
        $is = fn (ContractStatus $status): \Closure => fn (): bool => $this->contract()->status === $status;
        $service = fn (): ContractService => app(ContractService::class);
        $reason = fn (): TextInput => TextInput::make('reason')->label('Причина')->required()->maxLength(255);

        return [
            Action::make('sign')->label('Отметить подписанным')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn (): bool => ContractResource::isHead() && $this->contract()->status === ContractStatus::Draft)
                ->requiresConfirmation()->modalDescription('Помещения станут проданными, и по договору можно будет принимать оплату.')
                ->action(fn (Action $action) => self::attempt($action, fn () => $service()->sign(auth()->user(), $this->contract()), 'Помещения проданы')),
            $this->paymentAction(),
            $this->refundAction(),
            Action::make('download')->label('Скачать Word')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => response()->streamDownload(
                    fn () => print (base64_decode($this->contract()->document()->firstOrFail()->content)),
                    'dogovor-'.Str::slug($this->contract()->number).'.docx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
                )),
            Action::make('annul')->label('Аннулировать')->icon(Heroicon::OutlinedXCircle)->color('danger')->authorize('update')->visible($is(ContractStatus::Draft))
                ->modalDescription('Сделка останется в оформлении, и вы сможете составить новый договор.')->schema([$reason()])
                ->action(fn (array $data, Action $action) => self::attempt($action, fn () => $service()->annul(auth()->user(), $this->contract(), $data['reason']), 'Договор аннулирован')),
            Action::make('terminate')->label('Расторгнуть')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (): bool => ContractResource::isHead() && $this->contract()->status === ContractStatus::Signed)
                ->modalDescription(fn (): string => 'Помещения сразу вернутся в продажу. Получено от клиента: '.$this->contract()->money($this->contract()->paid()).'. Возврат денег бухгалтер проведёт отдельно.')
                ->schema([$reason()])
                ->action(fn (array $data, Action $action) => self::attempt($action, fn () => $service()->terminate(auth()->user(), $this->contract(), $data['reason']), 'Договор расторгнут')),
        ];
    }

    private function paymentAction(): Action
    {
        return Action::make('payment')->label('Внести оплату')->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => $this->isAccounting() && $this->contract()->status === ContractStatus::Signed && $this->contract()->balance() > 0)
            ->schema(fn (): array => PaymentForm::fields($this->contract(), $this->nextAmount()))
            ->action(fn (array $data, Action $action) => self::attempt($action,
                fn () => app(PaymentService::class)->receive(auth()->user(), $this->contract(), PaymentForm::data($data)), 'Оплата внесена'));
    }

    private function refundAction(): Action
    {
        return Action::make('refund')->label('Вернуть деньги')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
            ->visible(fn (): bool => $this->isAccounting() && $this->contract()->status === ContractStatus::Terminated && $this->contract()->paid() > 0)
            ->modalDescription('Запишите возврат, который уже выполнен. Сама система денег не переводит.')
            ->schema(fn (): array => PaymentForm::fields($this->contract(), $this->contract()->paid()))
            ->action(fn (array $data, Action $action) => self::attempt($action,
                fn () => app(PaymentService::class)->refund(auth()->user(), $this->contract(), PaymentForm::data($data)), 'Возврат записан'));
    }

    /** Mounted from the payment rows. */
    public function reverseAction(): Action
    {
        return Action::make('reverse')->label('Сторно')->link()->color('danger')->visible(fn (): bool => $this->isAccounting())
            ->modalHeading('Сторнировать запись')->modalDescription('Запись останется в истории, а рядом появится обратная на ту же сумму.')
            ->schema([TextInput::make('reason')->label('Причина')->required()->maxLength(255)])
            ->action(fn (array $data, array $arguments, Action $action) => self::attempt($action, fn () => app(PaymentService::class)->reverse(
                auth()->user(), $this->contract()->payments()->findOrFail($arguments['payment']), $data['reason'],
            ), 'Запись сторнирована'));
    }

    public function canReverse(Payment $payment): bool
    {
        return $this->isAccounting() && $payment->kind !== PaymentKind::Reversal && $payment->reversal === null;
    }

    private function isAccounting(): bool
    {
        return auth()->user()->can('create', Payment::class);
    }

    /** The rest of the first schedule row that is not covered yet. */
    private function nextAmount(): ?int
    {
        $row = collect($this->contract()->load('schedule')->statement())->first(fn (array $row): bool => $row['state'] !== 'paid');

        return $row ? $row['item']->amount - $row['covered'] : null;
    }
}
