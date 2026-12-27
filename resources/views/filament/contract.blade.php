<x-filament-panels::page>
    @vite('resources/css/chessboard.css')
    @php($status = $contract->status)

    <div class="ct">
        <dl class="ct-sums">
            <div><dt>Сумма</dt><dd>{{ $contract->money($contract->total) }}</dd></div>
            <div><dt>{{ $status === \App\Enums\ContractStatus::Terminated ? 'Не возвращено клиенту' : 'Оплачено' }}</dt><dd>{{ $contract->money($paid) }}</dd></div>
            @if ($status === \App\Enums\ContractStatus::Signed)
                <div><dt>Остаток</dt><dd>{{ $contract->money($contract->total - $paid) }}</dd></div>
                <div @class(['ct-late' => $overdue > 0])><dt>Просрочено</dt><dd>{{ $overdue ? $contract->money($overdue) : 'Нет' }}</dd></div>
            @endif
        </dl>

        <section class="ct-card">
            <h2>Условия</h2>
            <dl class="ct-list">
                <div><dt>Статус</dt><dd>{{ $status->getLabel() }}@if ($contract->close_reason): {{ $contract->close_reason }}@endif</dd></div>
                <div><dt>Дата договора</dt><dd>{{ $contract->date->format('d.m.Y') }}</dd></div>
                @if ($contract->signed_at)<div><dt>Подписан</dt><dd>{{ $contract->signed_at->format('d.m.Y H:i') }}</dd></div>@endif
                <div><dt>Клиент</dt><dd>{{ $contract->buyer['name'] }}<br>{{ $contract->buyer['phone'] }}</dd></div>
                <div><dt>Помещения</dt><dd>{{ \App\Filament\Resources\ContractResource::units($contract) }}</dd></div>
                @if ($contract->adjustment)
                    <div><dt>{{ $contract->adjustment < 0 ? 'Скидка' : 'Наценка' }}</dt><dd>{{ rtrim(rtrim(number_format(abs($contract->adjustment) / 100, 2, ',', ''), '0'), ',') }} %</dd></div>
                @endif
                @if ($contract->rate)<div><dt>Курс доллара</dt><dd>{{ \App\Enums\Currency::UZS->format($contract->rate) }}</dd></div>@endif
                <div><dt>Рассрочка</dt><dd>{{ $contract->months ? $contract->months.' мес.' : 'Одним платежом' }}</dd></div>
                <div><dt>Менеджер</dt><dd>{{ $contract->deal->manager->name }}</dd></div>
                <div><dt>Сделка</dt><dd><a class="cb-link" href="{{ \App\Filament\Resources\DealResource::getUrl('index', ['tableAction' => 'view', 'tableActionRecord' => $contract->deal_id]) }}">№ {{ $contract->deal_id }}</a></dd></div>
            </dl>
        </section>

        <section class="ct-main">
            <h2>Оплаты</h2>
            @if ($contract->payments->isEmpty())
                <p>{{ $status === \App\Enums\ContractStatus::Draft ? 'Оплату можно внести после подписания договора.' : 'Оплат пока нет.' }}</p>
            @else
                <div class="ct-scroll"><table class="cb-table">
                    <thead><tr><th>Дата</th><th>Запись</th><th>Способ</th><th class="num">Сумма</th><th><span class="sr-only">Действие</span></th></tr></thead>
                    <tbody>
                        @foreach ($contract->payments as $payment)
                            <tr>
                                <td>{{ $payment->paid_on->format('d.m.Y') }}</td>
                                <td>{{ $payment->kind->getLabel() }}@if ($payment->reverses) записи от {{ $payment->reverses->paid_on->format('d.m.Y') }}@endif
                                    <small>{{ collect([$payment->document ? '№ '.$payment->document : null, $payment->comment, $payment->user->name])->filter()->implode(' · ') }}</small></td>
                                <td>{{ $payment->method->getLabel() }}</td>
                                <td class="num">{{ $payment->currency->format($payment->amount) }}
                                    @if ($payment->rate)<small>{{ $contract->money($payment->contract_amount) }} по курсу {{ \App\Enums\Currency::UZS->format($payment->rate) }}</small>@endif</td>
                                <td>@if ($payment->reversal)Сторнирована @elseif ($this->canReverse($payment)){{ ($this->reverseAction)(['payment' => $payment->id]) }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            <h2>График</h2>
            <div class="ct-scroll"><table class="cb-table">
                <thead><tr><th>№</th><th>Срок</th><th class="num">Сумма</th><th class="num">Оплачено</th><th>Состояние</th></tr></thead>
                <tbody>
                    @foreach ($statement as $row)
                        <tr>
                            <td>{{ $row['item']->number }}</td>
                            <td>{{ $row['item']->due_on->format('d.m.Y') }}</td>
                            <td class="num">{{ $contract->money($row['item']->amount) }}</td>
                            <td class="num">{{ $row['covered'] ? $contract->money($row['covered']) : '—' }}</td>
                            <td><span class="ct-state" data-state="{{ $row['state'] }}">{{ __('sales.schedule_state.'.$row['state']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>

            <h2>История</h2>
            <ul class="ct-log">
                @foreach ($contract->activities as $activity)
                    <li><time>{{ $activity->created_at->format('d.m.Y H:i') }}</time> {{ $activity->label() }}{{ $activity->comment ? ': '.$activity->comment : '' }} <small>{{ $activity->user?->name ?? 'Система' }}</small></li>
                @endforeach
            </ul>
        </section>
    </div>
</x-filament-panels::page>
