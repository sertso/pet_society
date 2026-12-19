<?php

namespace App\Services;

use App\Models\Item;
use App\Models\PlayerCat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lazy daily decay of bonded cats (docs/GAME_DESIGN.md "Decay").
 * Every full period without feeding costs each bonded cat its rarity rate (plus a wrong-bed
 * penalty) unless a cat-sitter token covers that period. Below the threshold the cat leaves
 * and its bed goes back to the inventory. Applied on /state; no cron.
 */
class Decay
{
    public function __construct(private Inventory $inventory) {}

    /** @return array{periods:int, sitter_used:int, left:list<string>} */
    public function apply(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $result = ['periods' => 0, 'sitter_used' => 0, 'left' => []];
        if ($user->last_fed_at === null) {
            return $result; // never fed: nothing bonded yet
        }

        return DB::transaction(function () use ($user, $now, $result) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $hours = (int) config('porchlings.decay.period_hours');
            $anchor = $user->last_fed_at->max($user->decay_applied_until ?? $user->last_fed_at);
            $periods = intdiv(max(0, (int) $anchor->diffInSeconds($now, false)), $hours * 3600);
            if ($periods === 0) {
                return $result;
            }

            $cats = $user->playerCats()->where('status', 'bonded')->with(['cat', 'bed'])->lockForUpdate()->get();
            $tokens = (int) $user->sitter_tokens;
            $used = $cats->isEmpty() ? 0 : min($tokens, $periods); // no cats: keep the tokens
            $charged = $periods - $used;
            $threshold = (float) config('porchlings.bonding.leaves_below');

            foreach ($cats as $pc) {
                $rate = (float) config("porchlings.rarities.{$pc->cat->rarity}.daily_decay");
                if ($pc->bed && (int) $pc->bed->tier < $pc->cat->tier()) {
                    $rate += (float) config('porchlings.decay.wrong_bed');
                }
                $bonding = max((float) config('porchlings.bonding.min'), $pc->bonding - $rate * $charged);
                $fill = ['bonding' => $bonding];
                if ($bonding < $threshold) {
                    $fill += ['status' => 'left', 'bed_item_id' => null];
                    if ($pc->bed) {
                        $this->inventory->add($user, $pc->bed);
                    }
                    foreach (['head_item_id', 'neck_item_id'] as $worn) { // clothes come back too
                        if ($pc->{$worn} !== null) {
                            $this->inventory->add($user, Item::findOrFail($pc->{$worn}));
                            $fill[$worn] = null;
                        }
                    }
                    $result['left'][] = $pc->cat->slug;
                }
                $pc->forceFill($fill)->save();
            }

            $user->forceFill([
                'sitter_tokens' => $tokens - $used,
                'decay_applied_until' => $anchor->copy()->addHours($hours * $periods),
            ])->save();

            return ['periods' => $periods, 'sitter_used' => $used, 'left' => $result['left']];
        });
    }

    /** The cat that would leave first if the player misses the next period (for the leave warning). */
    public function nextToLeave(User $user): ?PlayerCat
    {
        $threshold = (float) config('porchlings.bonding.leaves_below');
        if ((int) $user->sitter_tokens > 0) {
            return null;
        }

        return $user->playerCats()->where('status', 'bonded')->with(['cat', 'bed'])->get()
            ->map(function (PlayerCat $pc) {
                $rate = (float) config("porchlings.rarities.{$pc->cat->rarity}.daily_decay");
                if ($pc->bed && (int) $pc->bed->tier < $pc->cat->tier()) {
                    $rate += (float) config('porchlings.decay.wrong_bed');
                }
                $pc->setAttribute('after_miss', $pc->bonding - $rate);

                return $pc;
            })
            ->filter(fn (PlayerCat $pc) => $pc->after_miss < $threshold)
            ->sortBy('after_miss')
            ->first();
    }

    /**
     * Called when the player feeds a cat: counts feeding days and grants sitter tokens.
     * A new feeding day starts one decay period after the last counted one.
     */
    public function recordFeeding(User $user, ?Carbon $now = null): void
    {
        $now ??= now();
        DB::transaction(function () use ($user, $now) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $hours = (int) config('porchlings.decay.period_hours');
            if ($user->feeding_day_counted_at && $user->feeding_day_counted_at->copy()->addHours($hours)->gt($now)) {
                return;
            }
            $days = (int) $user->feeding_days + 1;
            $fill = ['feeding_days' => $days, 'feeding_day_counted_at' => $now];
            if ($days % (int) config('porchlings.sitter.every_feeding_days') === 0) {
                $fill['sitter_tokens'] = min((int) config('porchlings.sitter.max_tokens'), (int) $user->sitter_tokens + 1);
            }
            $user->forceFill($fill)->save();
        });
    }
}
