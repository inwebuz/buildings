<?php

namespace App\Models;

use App\Enums\ContractStatus;
use App\Enums\Currency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Changed by ContractService and DealService only. */
class Contract extends Model
{
    protected $guarded = [];

    protected $hidden = ['buyer'];

    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class, 'currency' => Currency::class, 'date' => 'date',
            'buyer' => 'encrypted:array', 'signed_at' => 'datetime', 'closed_at' => 'datetime',
            'total' => 'integer', 'down_payment' => 'integer', 'rate' => 'integer', 'adjustment' => 'integer', 'months' => 'integer',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): HasMany
    {
        return $this->hasMany(ScheduleItem::class)->orderBy('number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function document(): HasOne
    {
        return $this->hasOne(ContractDocument::class);
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest('id');
    }

    /** A contract is seen by whoever sees its deal. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('deal', fn (Builder $deal) => $deal->visibleTo($user));
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }

    /** Adds paid_total and due_total, so that lists need no extra queries. */
    public function scopeWithBalance(Builder $query): void
    {
        $query->withSum('payments as paid_total', 'contract_amount')
            ->withSum(['schedule as due_total' => fn (Builder $schedule) => $schedule->where('due_on', '<', today()->toDateString())], 'amount');
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->where('status', ContractStatus::Signed)->whereRaw(
            '(select coalesce(sum(s.amount), 0) from payment_schedules s where s.contract_id = contracts.id and s.due_on < ?)
             > (select coalesce(sum(p.contract_amount), 0) from payments p where p.contract_id = contracts.id)',
            [today()->toDateString()],
        );
    }

    public function paid(): int
    {
        return (int) (array_key_exists('paid_total', $this->attributes) ? $this->attributes['paid_total'] : $this->payments()->sum('contract_amount'));
    }

    public function balance(): int
    {
        return $this->total - $this->paid();
    }

    /** A payment is late from the day after its due date. */
    public function overdue(): int
    {
        if ($this->status !== ContractStatus::Signed) {
            return 0;
        }
        $due = (int) (array_key_exists('due_total', $this->attributes) ? $this->attributes['due_total']
            : $this->schedule()->where('due_on', '<', today()->toDateString())->sum('amount'));

        return max(0, $due - $this->paid());
    }

    /**
     * Money covers the schedule from the first payment on.
     *
     * @return list<array{item: ScheduleItem, covered: int, state: 'paid'|'overdue'|'partial'|'waiting'}>
     */
    public function statement(): array
    {
        $left = max(0, $this->paid());

        return $this->schedule->map(function (ScheduleItem $item) use (&$left): array {
            $covered = min($left, $item->amount);
            $left -= $covered;

            return ['item' => $item, 'covered' => $covered, 'state' => match (true) {
                $covered === $item->amount => 'paid',
                $this->status === ContractStatus::Signed && $item->due_on->lt(today()) => 'overdue',
                $covered > 0 => 'partial',
                default => 'waiting',
            }];
        })->all();
    }

    public function money(int $amount): string
    {
        return $this->currency->format($amount);
    }

    public function title(): string
    {
        return 'Договор № '.$this->number;
    }
}
