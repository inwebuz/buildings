<?php

namespace App\Services\Sales;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class ExchangeRateService
{
    /** Takes today's rate from the central bank. A rate typed by a person is not overwritten. */
    public function fetch(): ExchangeRate
    {
        try {
            $row = Http::timeout(15)->retry(2, 500, throw: false)->acceptJson()->get(config('sales.rate_url'))->json('0');
        } catch (ConnectionException) {
            $row = null;
        }
        $usd = is_string($row['Rate'] ?? null) ? Currency::parse($row['Rate']) : null;
        $date = is_string($row['Date'] ?? null) && CarbonImmutable::canBeCreatedFromFormat($row['Date'], 'd.m.Y')
            ? CarbonImmutable::createFromFormat('!d.m.Y', $row['Date']) : null;
        // One dollar for one unit, within a sane range: a changed format must not reach contracts.
        if (($row['Ccy'] ?? null) !== 'USD' || (string) ($row['Nominal'] ?? '') !== '1' || $date === null || $usd < 1_000_00 || $usd > 1_000_000_00) {
            throw ValidationException::withMessages(['rate' => 'Не удалось получить курс с сайта Центрального банка. Введите его вручную.']);
        }

        return $this->find($date) ?? ExchangeRate::query()->create(['date' => $date, 'usd' => $usd, 'source' => 'cbu']);
    }

    public function set(User $user, string $date, int $usd): ExchangeRate
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $values = ['usd' => $usd, 'source' => 'manual', 'user_id' => $user->id];
        $rate = $this->find($day);
        $rate?->update($values);

        return $rate ?? ExchangeRate::query()->create(['date' => $day] + $values);
    }

    private function find(CarbonImmutable $date): ?ExchangeRate
    {
        return ExchangeRate::query()->whereDate('date', $date->toDateString())->first();
    }
}
