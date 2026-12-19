<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Bigger yard, up to `max_steps` per side (owner 2026-12-19). Each left step adds a food bowl;
 * each right step adds a bed spot with a Cozy box. Gold only for now; never changes odds.
 */
class YardExpansion
{
    public const SIDES = ['left', 'right'];

    public function __construct(private Ledger $ledger, private Inventory $inventory) {}

    public function bowls(User $user): int
    {
        return (int) config('porchlings.yard.bowls') + (int) $user->yard_left_steps;
    }

    /** How many bonded cats can live in the yard: one per bed spot. */
    public function bedSpots(User $user): int
    {
        return (int) $user->bed_spots;
    }

    /** The most bed spots a yard can have: the starter spot plus every right step. */
    public function bedRoom(): int
    {
        return 1 + (int) config('porchlings.expansion.right.max_steps');
    }

    /** Beds the player owns: under a cat or free in the inventory. */
    public function bedsOwned(User $user): int
    {
        $assigned = $user->playerCats()->where('status', 'bonded')->whereNotNull('bed_item_id')->count();
        $free = (int) $user->inventory()->whereHas('item', fn ($q) => $q->where('type', 'bed'))->sum('count');

        return $assigned + $free;
    }

    public function steps(User $user, string $side): int
    {
        return $side === 'left' ? (int) $user->yard_left_steps : max(0, (int) $user->bed_spots - 1);
    }

    public function expand(User $user, string $side): User
    {
        if (! in_array($side, self::SIDES, true)) {
            throw new GameRuleException('unknown_side', 'Unknown yard side.');
        }

        return DB::transaction(function () use ($user, $side) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->steps($user, $side) >= (int) config("porchlings.expansion.$side.max_steps")) {
                throw new GameRuleException('already_expanded', 'This side of the yard is as big as it gets.');
            }
            $this->ledger->debit($user, 'gold', (int) config("porchlings.expansion.$side.gold"), 'expansion');
            if ($side === 'left') {
                $user->forceFill(['yard_left' => true, 'yard_left_steps' => (int) $user->yard_left_steps + 1])->save();
            } else {
                $user->forceFill(['yard_right' => true, 'bed_spots' => (int) $user->bed_spots + 1])->save();
                $this->inventory->add($user, Item::where('slug', config('porchlings.expansion.right.bed'))->firstOrFail());
            }

            return $user;
        });
    }

    public function summary(User $user): array
    {
        return [
            'left' => (bool) $user->yard_left,
            'right' => (bool) $user->yard_right,
            'steps' => ['left' => $this->steps($user, 'left'), 'right' => $this->steps($user, 'right')],
            'max_steps' => array_map(fn ($cfg) => (int) $cfg['max_steps'], config('porchlings.expansion')),
            'bowls' => $this->bowls($user),
            'bed_spots' => $this->bedSpots($user),
            'beds' => $this->bedsOwned($user),
            'bed_room' => $this->bedRoom(),
            'prices' => array_map(fn ($cfg) => (int) $cfg['gold'], config('porchlings.expansion')),
        ];
    }
}
