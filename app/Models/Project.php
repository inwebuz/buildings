<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Spatie\Translatable\HasTranslations;

class Project extends Model
{
    use HasTranslations;

    protected $guarded = [];

    public array $translatable = ['name', 'description', 'address'];

    protected function casts(): array
    {
        return ['completion_date' => 'date', 'is_published' => 'boolean'];
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class)->orderBy('sort')->orderBy('id');
    }

    public function floorPlans(): HasMany
    {
        return $this->hasMany(FloorPlan::class);
    }

    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(Unit::class, Block::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
