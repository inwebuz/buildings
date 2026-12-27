{{-- Live preview inside the contract form. --}}
<div class="fi-quote" style="font-size: 14px" aria-live="polite">
    @if ($error)
        <p style="color: #a8443a">{{ $error }}</p>
    @elseif ($quote)
        @php($rows = $quote['schedule'])
        <p><b>Сумма договора: {{ $currency->format($quote['total']) }}</b>
            @if ($quote['rate'])
                <br>Курс {{ $quote['rate']->formatted() }} за $1 на {{ $quote['rate']->date->format('d.m.Y') }}
            @endif
        </p>
        <table style="width: 100%; margin-top: 8px">
            @foreach ($rows as $index => $row)
                @if ($index < 2 || $index === count($rows) - 1)
                    <tr>
                        <td style="padding: 3px 0">{{ $row['number'] }}</td>
                        <td>{{ \Carbon\Carbon::parse($row['due_on'])->format('d.m.Y') }}</td>
                        <td style="text-align: right; font-variant-numeric: tabular-nums">{{ $currency->format($row['amount']) }}</td>
                    </tr>
                @elseif ($index === 2)
                    <tr><td colspan="3" style="padding: 3px 0">… ещё {{ count($rows) - 3 }}</td></tr>
                @endif
            @endforeach
        </table>
    @endif
</div>
