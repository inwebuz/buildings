<?php

namespace App\Services\Sales;

use App\Enums\Currency;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class PaymentScheduleBuilder
{
    /**
     * The down payment, then equal monthly parts in whole currency units. The remainder goes to the last one.
     *
     * @param  int  $months  0 means one payment for the full price
     * @return list<array{number: int, due_on: string, amount: int}>
     */
    public static function build(int $total, int $down, int $months, CarbonInterface $firstDue): array
    {
        if ($total <= 0 || $months < 0 || $months > config('sales.instalment.max_months')) {
            throw ValidationException::withMessages(['contract' => 'Проверьте сумму и срок рассрочки.']);
        }
        if ($months === 0) {
            return [['number' => 1, 'due_on' => $firstDue->toDateString(), 'amount' => $total]];
        }
        $rest = $total - $down;
        $part = intdiv($rest, $months * Currency::MINOR_UNITS) * Currency::MINOR_UNITS;
        if ($down < 0 || $part <= 0) {
            throw ValidationException::withMessages(['contract' => 'Первый взнос должен быть меньше суммы договора.']);
        }

        $rows = $down > 0 ? [['number' => 1, 'due_on' => $firstDue->toDateString(), 'amount' => $down]] : [];
        for ($month = 1; $month <= $months; $month++) {
            $rows[] = [
                'number' => count($rows) + 1,
                // Counted from the first date, so that 31 January does not turn into the 28th for good.
                'due_on' => $firstDue->copy()->addMonthsNoOverflow($month)->toDateString(),
                'amount' => $month < $months ? $part : $rest - $part * ($months - 1),
            ];
        }

        return $rows;
    }
}
