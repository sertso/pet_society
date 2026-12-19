<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime', 'ended_at' => 'datetime', 'bonding_change' => 'float', 'gold_left' => 'integer'];
    }

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'food_item_id');
    }
}
