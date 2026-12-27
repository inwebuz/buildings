<x-filament-panels::page>
    @vite('resources/css/chessboard.css')

    @if ($preview === null)
        <p>Скачайте файл, измените в нём колонки «Цена» и «Валюта» и загрузите обратно. Перед записью вы увидите все изменения.</p>
    @else
        <p>Изменится: {{ count($preview['changes']) }}. Без изменений: {{ $preview['unchanged'] }}. С ошибками: {{ count($preview['errors']) }}.</p>

        @if ($preview['errors'])
            <section>
                <h2 class="font-semibold">Эти строки не будут применены</h2>
                <ul>
                    @foreach (array_slice($preview['errors'], 0, 50) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @if (count($preview['errors']) > 50)
                    <p>И ещё {{ count($preview['errors']) - 50 }}.</p>
                @endif
            </section>
        @endif

        @if ($preview['changes'])
            <div>{{ $this->applyAction }}</div>
            <table class="cb-table">
                <thead><tr><th>Помещение</th><th class="num">Было</th><th class="num">Станет</th></tr></thead>
                <tbody>
                    @foreach (array_slice($preview['changes'], 0, 200) as $change)
                        <tr><td>{{ $change['title'] }}</td><td class="num">{{ $change['old'] ?? 'без цены' }}</td><td class="num">{{ $change['new'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            @if (count($preview['changes']) > 200)
                <p>Показаны первые 200 изменений.</p>
            @endif
        @endif
    @endif
</x-filament-panels::page>
