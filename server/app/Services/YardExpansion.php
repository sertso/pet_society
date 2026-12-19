<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Bigger yard: the left side adds a food bowl, the right side adds bed spots. Gold only for now. */
class YardExpansion
{
    public const SIDES = ['left', 'right'];

    public function __construct(private Ledger $ledger, private Inventory $inventory) {}

    public function bowls(User $user): int
    {
        return (int) config('porchlings.yard.bowls') + $this->sum($user, 'bowls');
    }

    /** How many beds fit in the yard. */
    public function bedRoom(User $user): int
    {
        return (int) config('porchlings.yard.bed_room') + $this->sum($user, 'bed_room');
    }

    /** Beds the player owns: under a cat or free in the inventory. */
    public function bedsOwned(User $user): int
    {
        $assigned = $user->playerCats()->where('status', 'bonded')->whereNotNull('bed_item_id')->count();
        $free = (int) $user->inventory()->whereHas('item', fn ($q) => $q->where('type', 'bed'))->sum('count');

        return $assigned + $free;
    }

    /** How many bonded cats can live in the yard: one per opened bed spot, and only as many as fit. */
    public function bedSpots(User $user): int
    {
        return min((int) $user->bed_spots, $this->bedRoom($user));
    }

    /** Opens one more bed spot for gold; it comes with a Cozy box. */
    public function openSpot(User $user): User
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ((int) $user->bed_spots >= $this->bedRoom($user)) {
                throw new GameRuleException('no_bed_room', 'No room for another bed spot. Open the right side of the yard.');
            }
            $this->ledger->debit($user, 'gold', (int) config('porchlings.bed_spot.gold'), 'bed_spot');
            $user->forceFill(['bed_spots' => (int) $user->bed_spots + 1])->save();
            $this->inventory->add($user, Item::where('slug', config('porchlings.bed_spot.bed'))->firstOrFail());

            return $user;
        });
    }

    public function expand(User $user, string $side): User
    {
        if (! in_array($side, self::SIDES, true)) {
            throw new GameRuleException('unknown_side', 'Unknown yard side.');
        }

        return DB::transaction(function () use ($user, $side) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ($user->{'yard_'.$side}) {
                throw new GameRuleException('already_expanded', 'This side of the yard is already open.');
            }
            $this->ledger->debit($user, 'gold', (int) config("porchlings.expansion.$side.gold"), 'expansion');
            $user->forceFill(['yard_'.$side => true])->save();

            return $user;
        });
    }

    public function summary(User $user): array
    {
        return [
            'left' => (bool) $user->yard_left,
            'right' => (bool) $user->yard_right,
            'bowls' => $this->bowls($user),
            'bed_spots' => $this->bedSpots($user),
            'spot_price' => (int) config('porchlings.bed_spot.gold'),
            'beds' => $this->bedsOwned($user),
            'bed_room' => $this->bedRoom($user),
            'prices' => array_map(fn ($cfg) => (int) $cfg['gold'], config('porchlings.expansion')),
        ];
    }

    private function sum(User $user, string $key): int
    {
        $n = 0;
        foreach (self::SIDES as $side) {
            if ($user->{'yard_'.$side}) {
                $n += (int) config("porchlings.expansion.$side.$key", 0);
            }
        }

        return $n;
    }
}
