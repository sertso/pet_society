<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** One rewarded ad view: created when the player taps "watch", granted after AdMob's SSV callback. */
class AdReward extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['reward' => 'array', 'granted_at' => 'datetime'];
    }
}
