<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Services\Sales\ContractDocumentService;
use App\Services\Sales\PaymentScheduleBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_schedule_adds_up_to_the_last_tiyin(): void
    {
        foreach ([[100_000_033, 30_000_000, 7], [51_520_000_001, 0, 36], [9_999_999_999, 1, 60], [10_000, 100, 3]] as [$total, $down, $months]) {
            $rows = PaymentScheduleBuilder::build($total, $down, $months, CarbonImmutable::parse('2027-01-31'));
            $this->assertSame($total, array_sum(array_column($rows, 'amount')));
            $this->assertCount($months + ($down > 0 ? 1 : 0), $rows);
            $this->assertSame(range(1, count($rows)), array_column($rows, 'number'));
        }
        $this->assertSame([['number' => 1, 'due_on' => '2027-01-31', 'amount' => 500]], PaymentScheduleBuilder::build(500, 0, 0, CarbonImmutable::parse('2027-01-31')));
    }

    public function test_month_end_does_not_drift(): void
    {
        $rows = PaymentScheduleBuilder::build(1_000_000, 100_000, 3, CarbonImmutable::parse('2027-01-31'));
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], array_column($rows, 'due_on'));
    }

    public function test_impossible_terms_are_refused(): void
    {
        foreach ([[1000, 1000, 3], [1000, 5000, 3], [0, 0, 0], [1000, 0, 61], [100, 0, 12]] as [$total, $down, $months]) {
            try {
                PaymentScheduleBuilder::build($total, $down, $months, CarbonImmutable::today());
                $this->fail('Exception expected');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_currency_conversion_and_typing(): void
    {
        $this->assertSame(1_218_646_00, Currency::USD->convert(100_00, Currency::UZS, 1_218_646));
        $this->assertSame(100_00, Currency::UZS->convert(1_218_646_00, Currency::USD, 1_218_646));
        $this->assertSame(5, Currency::UZS->convert(5, Currency::UZS, 1));
        $this->assertSame(123_456_750, Currency::parse("1\u{00A0}234 567,5"));
        $this->assertSame(1_050, Currency::parse('10.50'));
        foreach (['', '-5', '1,234,567', '1.234', 'сто', '1e5'] as $wrong) {
            $this->assertNull(Currency::parse($wrong), $wrong);
        }
        $this->assertSame('одна тысяча двести тридцать четыре сум 05 тийин', ContractDocumentService::words(123_405, Currency::UZS));
    }
}
