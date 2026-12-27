<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Written by PaymentService only and never changed: a mistake is fixed with a reversal. */
class Payment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Оплаты не изменяются и не удаляются, только сторнируются.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class, 'method' => PaymentMethod::class, 'currency' => Currency::class,
            'paid_on' => 'date', 'amount' => 'integer', 'contract_amount' => 'integer', 'rate' => 'integer',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('contract', fn (Builder $contract) => $contract->visibleTo($user));
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }
}
