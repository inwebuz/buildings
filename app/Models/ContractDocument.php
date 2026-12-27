<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The Word file as it was generated, base64 inside an encrypted column: it holds passport data. */
class ContractDocument extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }
}
