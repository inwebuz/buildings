<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_price' => 'integer', 'new_price' => 'integer', 'old_currency' => Currency::class, 'new_currency' => Currency::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
