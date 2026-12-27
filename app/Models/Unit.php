<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Unit extends Model
{
    /** Status is changed by the sales services only, never by mass assignment. */
    protected $guarded = ['id', 'status'];

    protected $attributes = ['status' => 'free'];

    protected static function booted(): void
    {
        // Every way of changing a price (form, bulk change, import) leaves a trace here.
        static::updated(function (Unit $unit): void {
            if ($unit->wasChanged(['price', 'currency'])) {
                $old = [...$unit->only(['price', 'currency']), ...$unit->getPrevious()];
                $unit->priceChanges()->create([
                    'user_id' => auth()->id(),
                    'old_price' => $old['price'],
                    'old_currency' => $old['currency'],
                    'new_price' => $unit->price,
                    'new_currency' => $unit->currency,
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => UnitType::class,
            'status' => UnitStatus::class,
            'currency' => Currency::class,
            'area' => 'float',
            'living_area' => 'float',
            'price' => 'integer',
        ];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(PriceChange::class)->latest('id');
    }

    /** The deal that holds the unit now. */
    public function activeReservation(): HasOne
    {
        return $this->hasOne(Reservation::class, 'active_unit_id');
    }

    public function title(): string
    {
        return $this->type->getLabel().' № '.$this->number;
    }

    public function formattedPrice(): ?string
    {
        return $this->price === null ? null : $this->currency->format($this->price);
    }
}
