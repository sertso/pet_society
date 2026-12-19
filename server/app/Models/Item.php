<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['odds_bonus' => 'array', 'tier' => 'integer', 'gold_price' => 'integer', 'paid_price' => 'integer'];
    }
}
