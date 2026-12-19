<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Cat;
use App\Models\Item;
use App\Models\PlayerCat;
use App\Models\User;
use App\Models\Visit;
use App\Support\RandomSource;
use App\Support\WeightedPicker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cat visits while the game is open. The client only asks; the server decides
 * who comes, how bonding changes and how much gold is left.
 */
class VisitService
{
    public function __construct(
        private RandomSource $random,
        private Ledger $ledger,
        private Inventory $inventory,
        private Decay $decay,
        private YardExpansion $expansion,
        private CatCare $care,
    ) {}

    /** The first visit in the yard (older clients show one visitor). */
    public function current(User $user): ?Visit
    {
        return $this->active($user)->first();
    }

    /**
     * Visits in the yard (arrived or fed), oldest first, after expiring ignored visitors.
     *
     * @return Collection<int, Visit>
     */
    public function active(User $user): Collection
    {
        $patience = (int) config('porchlings.visits.patience_seconds');

        return $user->visits()->whereIn('status', ['arrived', 'fed'])->orderBy('id')->get()
            ->reject(function (Visit $visit) use ($user, $patience) {
                if ($visit->status === 'arrived' && $visit->arrived_at->diffInSeconds(now()) > $patience) {
                    $visit->forceFill(['status' => 'left', 'ended_at' => now()])->save();
                    $user->forceFill(['last_visit_ended_at' => now()])->save();

                    return true;
                }

                return false;
            })->values();
    }

    /**
     * Called by the client while the yard is open. Returns every visitor in the yard; a new one
     * arrives when a bowl is free and the interval since the last arrival or departure has passed.
     *
     * @return Collection<int, Visit>
     */
    public function tick(User $user): Collection
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $active = $this->active($user);
            $bowls = $this->expansion->bowls($user);
            if ($active->count() >= $bowls) {
                return $active;
            }
            $interval = (int) config('porchlings.visits.interval_seconds');
            $last = collect([$user->last_visit_ended_at, $active->max('arrived_at')])->filter()->max();
            if ($last && $last->diffInSeconds(now()) < $interval) {
                return $active;
            }
            $cat = $this->rollCat($user, $active->pluck('cat_id')->all());
            if (! $cat) {
                return $active;
            }
            $bowl = collect(range(0, $bowls - 1))->diff($active->pluck('bowl'))->first();

            return $active->push($user->visits()->create([
                'cat_id' => $cat->id, 'status' => 'arrived', 'arrived_at' => now(), 'bowl' => $bowl,
            ]));
        });
    }

    /** @param  int[]  $exclude  cats already in the yard */
    public function rollCat(User $user, array $exclude = []): ?Cat
    {
        $toys = Item::query()->where('type', 'toy')
            ->whereIn('id', $user->yardSlots()->select('item_id'))->get();
        $bonded = $user->playerCats()->where('status', 'bonded')->pluck('cat_id')->all();
        $bondings = $user->playerCats()->pluck('bonding', 'cat_id')->all();
        $pool = Cat::query()->whereNotIn('id', [...$bonded, ...$exclude])->get()->groupBy('rarity');
        if ($pool->isEmpty()) {
            return null;
        }

        $rarityWeights = [];
        foreach (config('porchlings.rarities') as $rarity => $cfg) {
            if (! $pool->has($rarity)) {
                continue;
            }
            $bonus = $toys->sum(fn (Item $t) => (float) ($t->odds_bonus[$rarity] ?? 0));
            $rarityWeights[$rarity] = $cfg['base_odds'] * (1 + $bonus);
        }
        $picker = new WeightedPicker($this->random);
        $rarity = $picker->pick($rarityWeights);

        $k = (float) config('porchlings.cat_pick.bonding_k');
        // Cats waiting at full bonding for a free bed get no pick bonus (no farming them for gold).
        $roomFree = count($bonded) < $this->expansion->bedSpots($user);
        $maxBond = (float) config('porchlings.bonding.max');
        $fav = (float) config('porchlings.cat_pick.favorite_toy_bonus');
        $toyIds = $toys->pluck('id')->all();
        $catWeights = [];
        foreach ($pool[$rarity] as $cat) {
            $b = (float) ($bondings[$cat->id] ?? 0);
            if (! $roomFree && $b >= $maxBond) {
                $b = 0;
            }
            $catWeights[$cat->id] = (1 + $k * $b) * (1 + (in_array($cat->favorite_item_id, $toyIds, true) ? $fav : 0));
        }

        return $pool[$rarity]->firstWhere('id', $picker->pick($catWeights));
    }

    public function feed(User $user, Visit $visit, Item $food): Visit
    {
        return DB::transaction(function () use ($user, $visit, $food) {
            // Lock the player first: two bowls can be fed at once and must not over-fill the beds.
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            // Charge missed days before feeding moves last_fed_at forward.
            $this->decay->apply($user);
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->first();
            $patience = (int) config('porchlings.visits.patience_seconds');
            if ($visit->user_id !== $user->id || $visit->status !== 'arrived'
                || $visit->arrived_at->diffInSeconds(now()) > $patience) {
                throw new GameRuleException('visit_not_waiting', 'This cat is not waiting for food.');
            }
            if ($food->type !== 'food') {
                throw new GameRuleException('not_food', 'That is not food.');
            }
            $this->inventory->take($user, $food);

            $cat = $visit->cat;
            $pc = PlayerCat::firstOrCreate(['user_id' => $user->id, 'cat_id' => $cat->id], ['status' => 'visitor', 'bonding' => 0, 'visits_count' => 0]);
            $change = $this->bondingChange((int) $food->tier, $cat->tier(), $this->isFirstBond($user, $pc));
            $cfg = config('porchlings.bonding');
            $bonding = max($cfg['min'], min($cfg['max'], $pc->bonding + $change));
            // A cat only moves in when a bed spot is free; until then it keeps visiting at full bonding.
            $room = $user->playerCats()->where('status', 'bonded')->count() < $this->expansion->bedSpots($user->fresh());
            $pc->forceFill([
                'bonding' => $bonding,
                'visits_count' => $pc->visits_count + 1,
                'status' => $bonding >= $cfg['bonded_at'] && $room ? 'bonded' : $pc->status,
            ])->save();

            [$min, $max] = config("porchlings.rarities.{$cat->rarity}.gold");
            $visit->forceFill([
                'status' => 'fed',
                'food_item_id' => $food->id,
                'bonding_change' => $change,
                'gold_left' => self::goldDrop($this->random->int($min, $max), (int) $food->tier, $cat->tier(), config('porchlings.gold_by_tier_diff')),
            ])->save();
            $user->forceFill(['last_fed_at' => now()])->save();
            $this->care->assignFreeBeds($user);
            $this->decay->recordFeeding($user);

            return $visit;
        });
    }

    public function collect(User $user, Visit $visit): Visit
    {
        return DB::transaction(function () use ($user, $visit) {
            $visit = Visit::whereKey($visit->id)->lockForUpdate()->first();
            if ($visit->user_id !== $user->id || $visit->status !== 'fed') {
                throw new GameRuleException('nothing_to_collect', 'There is no gold to collect.');
            }
            $this->ledger->credit($user, 'gold', $visit->gold_left, 'visit', $visit);
            $this->settleWaitingCat($user, $visit);
            $visit->forceFill(['status' => 'collected', 'ended_at' => now()])->save();
            $user->forceFill(['last_visit_ended_at' => now()])->save();

            return $visit;
        });
    }

    /**
     * A cat that reached full bonding without a free bed moves in if a bed is free by the time its
     * coin is collected; otherwise it goes home and loses `bonding.no_room_penalty`.
     */
    private function settleWaitingCat(User $user, Visit $visit): void
    {
        $cfg = config('porchlings.bonding');
        $user = User::whereKey($user->id)->lockForUpdate()->first(); // user before player_cat, like release()
        $pc = PlayerCat::where('user_id', $user->id)->where('cat_id', $visit->cat_id)->lockForUpdate()->first();
        if (! $pc || $pc->status === 'bonded' || $pc->bonding < $cfg['bonded_at']) {
            return;
        }
        if ($user->playerCats()->where('status', 'bonded')->count() < $this->expansion->bedSpots($user)) {
            $pc->forceFill(['status' => 'bonded'])->save();
            $this->care->assignFreeBeds($user);

            return;
        }
        $pc->forceFill(['bonding' => max($cfg['min'], $pc->bonding - (float) $cfg['no_room_penalty'])])->save();
    }

    /** Gold left by a fed cat: less when the food is below the cat's tier (config gold_by_tier_diff). */
    public static function goldDrop(int $base, int $foodTier, int $catTier, array $table): int
    {
        $diff = max(min(array_keys($table)), min(0, $foodTier - $catTier));

        return max(1, (int) round($base * (float) $table[$diff]));
    }

    public function bondingChange(int $foodTier, int $catTier, bool $firstBond = false): float
    {
        $table = config('porchlings.bonding.by_tier_diff');
        $diff = max(min(array_keys($table)), min(max(array_keys($table)), $foodTier - $catTier));
        $change = (float) $table[$diff];
        if ($firstBond && $change > 0) {
            $change *= (float) config('porchlings.bonding.first_bond_multiplier');
        }

        return $change;
    }

    /** Fast first bond: the first cat a new player feeds gets the boost until any cat bonds. */
    private function isFirstBond(User $user, PlayerCat $pc): bool
    {
        if ($user->playerCats()->where('status', 'bonded')->exists()) {
            return false;
        }
        if ($user->first_bond_cat_id === null) {
            $user->forceFill(['first_bond_cat_id' => $pc->cat_id])->save();
        }

        return $user->first_bond_cat_id === $pc->cat_id;
    }
}
