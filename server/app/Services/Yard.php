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
            $slots = $user->yardSlots()->lockForUpdate()->get();
            if ($slots->count() >= (int) config('porchlings.yard.max_slots')) {
                throw new GameRuleException('yard_full', 'The yard is full.');
            }
            if ($slots->contains(fn (YardSlot $s) => $s->x === $x && $s->y === $y)) {
                throw new GameRuleException('tile_taken', 'Something is already there.');
            }
            $this->inventory->take($user, $item);

            return $user->yardSlots()->create(['item_id' => $item->id, 'x' => $x, 'y' => $y]);
        });
    }

    public function remove(User $user, YardSlot $slot): void
    {
        DB::transaction(function () use ($user, $slot) {
            $deleted = YardSlot::whereKey($slot->id)->where('user_id', $user->id)->delete();
            if ($deleted !== 1) { // already removed by a concurrent request, or not yours
                throw new GameRuleException('not_your_slot', 'That is not in your yard.');
            }
            $this->inventory->add($user, $slot->item);
        });
    }
}
