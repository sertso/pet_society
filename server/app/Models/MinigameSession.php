<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class MinigameSession extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['puzzle' => 'array', 'finished_at' => 'datetime', 'won' => 'boolean'];
    }
}
