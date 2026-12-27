<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleItem extends Model
{
    protected $table = 'payment_schedules';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'integer'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
