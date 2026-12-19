<?php

namespace App\Services;

use App\Models\Item;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

class PlayerSetup
{
    public function __construct(private Ledger $ledger, private Inventory $inventory) {}

    public function createGuest(string $locale = 'en'): User
    {
        return DB::transaction(function () use ($locale) {
            $user = User::create(['name' => 'Guest', 'auth_provider' => 'guest', 'locale' => $locale]);
            Wallet::forceCreate(['user_id' => $user->id, 'gold' => 0, 'paid' => 0]);
            $gold = (int) config('porchlings.wallet.starting_gold');
            if ($gold > 0) {
                $this->ledger->credit($user, 'gold', $gold, 'starter');
            }
            foreach (config('porchlings.starter_items', []) as $slug => $count) {
                $this->inventory->add($user, Item::where('slug', $slug)->firstOrFail(), $count);
            }

            return $user;
        });
    }
}
