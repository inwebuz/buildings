<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\DealStage;
use App\Models\Concerns\BelongsToManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Stage and units are changed by DealService only. */
class Deal extends Model
{
    use BelongsToManager;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['stage' => DealStage::class, 'currency' => Currency::class, 'closed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'deal_units')->withPivot('price');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->latest('id');
    }

    /** The contract in force: a draft or a signed one. */
    public function activeContract(): HasOne
    {
        return $this->hasOne(Contract::class, 'active_deal_id');
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest('id');
    }

    public function total(): int
    {
        return (int) $this->units->sum('pivot.price');
    }
}
