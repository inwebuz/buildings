<?php

namespace App\Models;

use App\Models\Concerns\BelongsToManager;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use BelongsToManager;

    protected $guarded = [];

    protected $hidden = ['passport', 'pinfl', 'address'];

    protected function casts(): array
    {
        return ['passport' => 'encrypted', 'pinfl' => 'encrypted', 'address' => 'encrypted'];
    }

    protected function phone(): Attribute
    {
        return Attribute::set(fn (string $value): string => Phone::normalize($value) ?? $value);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }
}
