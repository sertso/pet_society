<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** Matches the column default, so a just-created user has its first bed spot in memory too. */
    protected $attributes = ['bed_spots' => 1, 'yard_left_steps' => 0];

    protected $fillable = ['name', 'email', 'password', 'auth_provider', 'locale'];

    protected $hidden = ['password', 'remember_token', 'google_sub'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_fed_at' => 'datetime',
            'last_visit_ended_at' => 'datetime',
            'yard_left' => 'boolean',
            'yard_right' => 'boolean',
            'decay_applied_until' => 'datetime',
            'feeding_day_counted_at' => 'datetime',
            'last_gift_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function inventory(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function playerCats(): HasMany
    {
        return $this->hasMany(PlayerCat::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function yardSlots(): HasMany
    {
        return $this->hasMany(YardSlot::class);
    }
}
