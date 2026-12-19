<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlayerCat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bonding' => 'float', 'visits_count' => 'integer', 'last_petted_at' => 'datetime'];
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'bed_item_id');
    }

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class);
    }
}
