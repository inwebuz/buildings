@php($money = fn (array $sums): string => collect($sums)->map(fn (int $sum, string $code): string => '<span>'.e(\App\Enums\Currency::from($code)->format($sum)).'</span>')->implode(' ') ?: '0')
<x-filament-panels::page>
    @vite('resources/css/chessboard.css')
    <div class="ct" style="grid-template-columns: minmax(0, 1fr)">
        <div class="cb-bar">
            <label>С <input type="date" wire:model.live.blur="from" class="ct-date"></label>
            <label>По <input type="date" wire:model.live.blur="to" class="ct-date"></label>
        </div>

        <dl class="ct-sums">
            <div><dt>Подписано договоров: {{ $sales['signed'] }}</dt><dd>{!! $money($sales['sums']) !!}</dd></div>
            <div><dt>Поступило денег</dt><dd>{!! $money($receipts['sums']) !!}</dd></div>
            <div><dt>Продано помещений</dt><dd>{{ $sales['units'] }}</dd><small>{{ number_format($sales['area'], 1, ',', ' ') }} м²</small></div>
            <div><dt>Расторгнуто договоров: {{ $sales['terminated'] }}</dt><dd>{!! $money($sales['terminated_sums']) !!}</dd></div>
        </dl>

        <section class="ct-main">
            <h2>Поступления по месяцам</h2>
            @if ($receipts['months'])
                <div class="ct-scroll"><table class="cb-table">
                    <thead><tr><th>Месяц</th><th class="num">Сумма</th></tr></thead>
                    <tbody>@foreach ($receipts['months'] as $row)<tr><td>{{ $row['month'] }}</td><td class="num">{!! $money($row['sums']) !!}</td></tr>@endforeach</tbody>
                </table></div>
            @else
                <p>За этот период оплат нет.</p>
            @endif

            <h2>Просрочка на сегодня</h2>
            <p>В ближайшие 30 дней по графикам ожидается: {!! $money($expected) !!}</p>
            @if ($debts)
                <div class="ct-scroll"><table class="cb-table">
                    <thead><tr><th>Договор</th><th>Клиент</th><th>Менеджер</th><th class="num">Дней</th><th class="num">Просрочено</th><th class="num">Остаток</th></tr></thead>
                    <tbody>
                        @foreach ($debts as $row)
                            <tr>
                                <td><a class="cb-link" href="{{ \App\Filament\Resources\ContractResource::getUrl('view', ['record' => $row['contract']]) }}">{{ $row['contract']->number }}</a></td>
                                <td>{{ $row['contract']->deal->client->name }}<small>{{ $row['contract']->deal->client->phone }}</small></td>
                                <td>{{ $row['contract']->deal->manager->name }}</td>
                                <td class="num">{{ $row['days'] }}</td>
                                <td class="num">{{ $row['contract']->money($row['overdue']) }}</td>
                                <td class="num">{{ $row['contract']->money($row['balance']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @else
                <p>Просроченных платежей нет.</p>
            @endif

            <h2>Менеджеры</h2>
            <div class="ct-scroll"><table class="cb-table">
                <thead><tr><th>Менеджер</th><th class="num">Новых сделок</th><th class="num">Отменено</th><th class="num">Договоров</th><th class="num">Сумма договоров</th><th class="num">Поступило</th></tr></thead>
                <tbody>
                    @foreach ($managers as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="num">{{ $row['opened'] }}</td><td class="num">{{ $row['lost'] }}</td><td class="num">{{ $row['signed'] }}</td>
                            <td class="num">{!! $money($row['sums']) !!}</td><td class="num">{!! $money($row['receipts']) !!}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    </div>
</x-filament-panels::page>
