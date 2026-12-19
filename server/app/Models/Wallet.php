<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Balances change only through App\Services\Ledger. */
class Wallet extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['gold' => 'integer', 'paid' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
