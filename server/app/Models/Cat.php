<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cat extends Model
{
    protected $guarded = ['id'];

    public function favoriteItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'favorite_item_id');
    }

    public function tier(): int
    {
        return (int) config("porchlings.rarities.{$this->rarity}.tier");
    }
}
