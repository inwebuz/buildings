<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Block extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['position_x' => 'float', 'position_y' => 'float', 'rotation' => 'float', 'floor_height' => 'float'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class)->orderBy('number');
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }
}
