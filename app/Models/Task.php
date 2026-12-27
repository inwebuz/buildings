<?php

namespace App\Models;

use App\Models\Concerns\BelongsToManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use BelongsToManager;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function managerColumn(): string
    {
        return 'user_id';
    }
}
