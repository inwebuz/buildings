<?php

namespace App\Models;

use App\Enums\Currency;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExchangeRate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'usd' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The central bank does not publish on days off, so the last known rate stays in force for a while. */
    public static function forDate(CarbonInterface $date): ?self
    {
        return static::query()->where('date', '<', $date->copy()->addDay()->toDateString())
            ->where('date', '>=', $date->copy()->subDays(config('sales.rate_valid_days'))->toDateString())
            ->orderByDesc('date')->first();
    }

    public function formatted(): string
    {
        return Currency::UZS->format($this->usd);
    }
}
