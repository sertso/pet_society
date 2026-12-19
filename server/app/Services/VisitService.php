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
    ) {}

    /** The visit currently in the yard (arrived or fed), after expiring an ignored visitor. */
    public function current(User $user): ?Visit
    {
        $visit = $user->visits()->whereIn('status', ['arrived', 'fed'])->latest('id')->first();
        $patience = (int) config('porchlings.visits.patience_seconds');
        if ($visit && $visit->status === 'arrived' && $visit->arrived_at->diffInSeconds(now()) > $patience) {
            $visit->forceFill(['status' => 'left', 'ended_at' => now()])->save();
            $user->forceFill(['last_visit_ended_at' => now()])->save();

            return null;
        }

        return $visit;
    }

    /** Called by the client while the yard is open. Returns the visitor, new or existing. */
    public function tick(User $user): ?Visit
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ($visit = $this->current($user)) {
                return $visit;
            }
            $interval = (int) config('porchlings.visits.interval_seconds');
            if ($user->last_visit_ended_at && $user->last_visit_ended_at->diffInSeconds(now()) < $interval) {
                return null;
            }
            $cat = $this->rollCat($user);
            if (! $cat) {
                return null;
            }

            return $user->visits()->create(['cat_id' => $cat->id, 'status' => 'arrived', 'arrived_at' => now()]);
        });
    }

    public function rollCat(User $user): ?Cat
    {
        $toys = Item::query()->where('type', 'toy')
            ->whereIn('id', $user->yardSlots()->select('item_id'))->get();
        $bonded = $user->playerCats()->where('status', 'bonded')->pluck('cat_id')->all();
        $bondings = $user->playerCats()->pluck('bonding', 'cat_id')->all();
        $pool = Cat::query()->whereNotIn('id', $bonded)->get()->groupBy('rarity');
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
        $fav = (float) config('porchlings.cat_pick.favorite_toy_bonus');
        $toyIds = $toys->pluck('id')->all();
        $catWeights = [];
        foreach ($pool[$rarity] as $cat) {
            $b = (float) ($bondings[$cat->id] ?? 0);
            $catWeights[$cat->id] = (1 + $k * $b) * (1 + (in_array($cat->favorite_item_id, $toyIds, true) ? $fav : 0));
        }

        return $pool[$rarity]->firstWhere('id', $picker->pick($catWeights));
    }

    public function feed(User $user, Visit $visit, Item $food): Visit
    {
        return DB::transaction(function () use ($user, $visit, $food) {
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
            $pc->forceFill([
                'bonding' => $bonding,
                'visits_count' => $pc->visits_count + 1,
                'status' => $bonding >= $cfg['bonded_at'] ? 'bonded' : $pc->status,
            ])->save();

            [$min, $max] = config("porchlings.rarities.{$cat->rarity}.gold");
            $visit->forceFill([
                'status' => 'fed',
                'food_item_id' => $food->id,
                'bonding_change' => $change,
                'gold_left' => $this->random->int($min, $max),
            ])->save();
            $user->forceFill(['last_fed_at' => now()])->save();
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
            $visit->forceFill(['status' => 'collected', 'ended_at' => now()])->save();
            $user->forceFill(['last_visit_ended_at' => now()])->save();

            return $visit;
        });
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
