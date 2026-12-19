<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\User;
use App\Models\YardSlot;
use Illuminate\Support\Facades\DB;

class Yard
{
    public const PLACEABLE = ['toy', 'decor', 'bed'];

    public function __construct(private Inventory $inventory) {}

    public function place(User $user, Item $item, int $x, int $y): YardSlot
    {
        if (! in_array($item->type, self::PLACEABLE, true)) {
            throw new GameRuleException('not_placeable', 'This item cannot be placed in the yard.');
        }

        return DB::transaction(function () use ($user, $item, $x, $y) {
            $this->inventory->take($user, $item);

            return $user->yardSlots()->create(['item_id' => $item->id, 'x' => $x, 'y' => $y]);
        });
    }

    public function remove(User $user, YardSlot $slot): void
    {
        if ($slot->user_id !== $user->id) {
            throw new GameRuleException('not_your_slot', 'That is not in your yard.');
        }
        DB::transaction(function () use ($user, $slot) {
            $this->inventory->add($user, $slot->item);
            $slot->delete();
        });
    }
}
