<?php

namespace App\Models;

use App\Support\PlanGeometry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Validation\ValidationException;

class FloorPlan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['geometry' => 'array', 'meters_per_pixel' => 'float'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class);
    }

    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(Unit::class, Floor::class);
    }

    /** Units are bound to shapes by code, so a code in use must survive the edit. */
    public function saveGeometry(array $geometry, ?float $metersPerPixel = null): void
    {
        $geometry = PlanGeometry::validate($geometry);
        $missing = $this->units()->distinct()->pluck('plan_code')->diff(array_column($geometry['units'], 'code'));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'geometry' => 'К этим контурам привязаны помещения, их нельзя удалить или переименовать: '.$missing->implode(', '),
            ]);
        }

        $this->update(['geometry' => $geometry, 'meters_per_pixel' => $metersPerPixel ?? $this->meters_per_pixel]);
    }
}
