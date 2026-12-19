<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\InventoryItem;
use App\Models\Item;
use App\Models\User;

class Inventory
{
    public function add(User $user, Item $item, int $count = 1): void
    {
        $row = InventoryItem::firstOrCreate(['user_id' => $user->id, 'item_id' => $item->id], ['count' => 0]);
        $row->increment('count', $count);
    }

    public function take(User $user, Item $item, int $count = 1): void
    {
        $taken = InventoryItem::where('user_id', $user->id)->where('item_id', $item->id)
            ->where('count', '>=', $count)->decrement('count', $count);
        if ($taken === 0) {
            throw new GameRuleException('not_in_inventory', "No {$item->name} left.");
        }
    }
}
