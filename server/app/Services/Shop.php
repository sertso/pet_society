<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Shop
{
    public function __construct(private Ledger $ledger, private Inventory $inventory, private YardExpansion $expansion) {}

    /** Gold purchases only for now; paid currency stays behind a flag (CLAUDE.md). */
    public function buyWithGold(User $user, Item $item, int $quantity): void
    {
        if ($item->gold_price === null || ! in_array($item->type, ['food', 'toy', 'bed', 'decor', 'accessory', 'clothing'], true)) {
            throw new GameRuleException('not_for_gold', 'This item cannot be bought with gold.');
        }
        DB::transaction(function () use ($user, $item, $quantity) {
            if ($item->type === 'bed') {
                $user = User::whereKey($user->id)->lockForUpdate()->first();
                if ($this->expansion->bedsOwned($user) + $quantity > $this->expansion->bedRoom($user)) {
                    throw new GameRuleException('no_bed_room', 'No room for another bed. Open the right side of the yard.');
                }
            }
            // Food: $quantity counts packs (config food_pack items each); gold_price is per pack.
            $units = $item->type === 'food' ? $quantity * (int) config('porchlings.food_pack') : $quantity;
            $this->ledger->debit($user, 'gold', $item->gold_price * $quantity, 'shop', $item);
            $this->inventory->add($user, $item, $units);
        });
    }
}
