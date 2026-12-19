<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Shop
{
    public function __construct(private Ledger $ledger, private Inventory $inventory) {}

    /** Gold purchases only for now; paid currency stays behind a flag (CLAUDE.md). */
    public function buyWithGold(User $user, Item $item, int $quantity): void
    {
        if ($item->gold_price === null || ! in_array($item->type, ['food', 'toy', 'bed', 'decor'], true)) {
            throw new GameRuleException('not_for_gold', 'This item cannot be bought with gold.');
        }
        DB::transaction(function () use ($user, $item, $quantity) {
            $this->ledger->debit($user, 'gold', $item->gold_price * $quantity, 'shop', $item);
            $this->inventory->add($user, $item, $quantity);
        });
    }
}
