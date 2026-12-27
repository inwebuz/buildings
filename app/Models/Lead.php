<?php

namespace App\Models;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Models\Concerns\BelongsToManager;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    use BelongsToManager;

    protected $guarded = [];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['status' => LeadStatus::class, 'source' => LeadSource::class];
    }

    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value): string => Phone::normalize($value) ?? $value);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function unassignedIsVisible(): bool
    {
        return true;
    }
}
