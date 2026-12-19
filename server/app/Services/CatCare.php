<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Cat;
use App\Models\Item;
use App\Models\PlayerCat;
use App\Models\User;
use App\Support\NameFilter;
use Illuminate\Support\Facades\DB;

/** Naming a bonded cat and giving it a bed. */
class CatCare
{
    public function __construct(private Inventory $inventory, private NameFilter $names, private YardExpansion $expansion) {}

    /**
     * Let a resident go (it becomes a visitor again later, bed back to inventory). With $for, the
     * cat waiting at full bonding for a bed moves in right away.
     *
     * @return array{released: string, moved_in: ?string}
     */
    public function release(User $user, string $catSlug, ?string $for = null): array
    {
        return DB::transaction(function () use ($user, $catSlug, $for) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $pc = PlayerCat::whereKey($this->bonded($user, $catSlug)->id)->lockForUpdate()->first();
            if ($pc->bed_item_id) {
                $this->inventory->add($user, Item::find($pc->bed_item_id));
            }
            $this->returnWorn($user, $pc);
            // Like a cat that left by decay: it may visit again, with bonding just below the leave line.
            $leftAt = max(0, (float) config('porchlings.bonding.leaves_below') - 1);
            $pc->forceFill(['status' => 'left', 'bed_item_id' => null, 'bonding' => min($pc->bonding, $leftAt)])->save();

            $movedIn = null;
            if ($for !== null) {
                $cat = Cat::where('slug', $for)->first();
                $waiting = $cat ? PlayerCat::where('user_id', $user->id)->where('cat_id', $cat->id)->lockForUpdate()->first() : null;
                if (! $waiting || $waiting->status === 'bonded' || $waiting->bonding < config('porchlings.bonding.bonded_at')) {
                    throw new GameRuleException('not_waiting', 'That cat is not waiting for a bed.');
                }
                if ($user->playerCats()->where('status', 'bonded')->count() < $this->expansion->bedSpots($user)) {
                    $waiting->forceFill(['status' => 'bonded'])->save();
                    $movedIn = $for;
                }
            }

            $this->assignFreeBeds($user);

            return ['released' => $catSlug, 'moved_in' => $movedIn];
        });
    }

    /**
     * Every bonded cat sleeps in its own bed: give cats without one a free bed from the inventory,
     * the cheapest that matches their tier, else the best there is.
     */
    public function assignFreeBeds(User $user): void
    {
        DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first(); // lock order: user, then player_cats
            $cats = $user->playerCats()->where('status', 'bonded')->whereNull('bed_item_id')->with('cat')->lockForUpdate()->get()
                ->sortByDesc(fn (PlayerCat $pc) => $pc->cat->tier());
            foreach ($cats as $pc) {
                $free = $user->inventory()->where('count', '>', 0)->with('item')->get()
                    ->filter(fn ($row) => $row->item->type === 'bed')->map(fn ($row) => $row->item);
                if ($free->isEmpty()) {
                    return;
                }
                $tier = $pc->cat->tier();
                $bed = $free->filter(fn (Item $b) => $b->tier >= $tier)->sortBy('tier')->first() ?? $free->sortByDesc('tier')->first();
                $this->inventory->take($user, $bed);
                $pc->forceFill(['bed_item_id' => $bed->id])->save();
            }
        });
    }

    /**
     * Petting a resident restores a little bonding, once per cooldown (config petting).
     *
     * @return array{cat: string, bonding: float, gained: float}
     */
    public function pet(User $user, string $catSlug): array
    {
        return DB::transaction(function () use ($user, $catSlug) {
            User::whereKey($user->id)->lockForUpdate()->first(); // lock order: user, then player_cats
            $pc = PlayerCat::whereKey($this->bonded($user, $catSlug)->id)->lockForUpdate()->first();
            if ($pc->status !== 'bonded') { // let go meanwhile
                throw new GameRuleException('cat_not_bonded', 'Only cats that live in your yard can be petted for bonding.');
            }
            $cfg = config('porchlings.petting');
            $gained = 0.0;
            if (! $pc->last_petted_at || $pc->last_petted_at->diffInHours(now()) >= (int) $cfg['cooldown_hours']) {
                $max = (float) config('porchlings.bonding.max');
                $gained = max(0.0, min($max, $pc->bonding + (float) $cfg['bonding']) - $pc->bonding);
                $pc->forceFill(['bonding' => $pc->bonding + $gained, 'last_petted_at' => now()])->save();
            }

            return ['cat' => $catSlug, 'bonding' => (float) $pc->bonding, 'gained' => $gained];
        });
    }

    public function bonded(User $user, string $catSlug): PlayerCat
    {
        $cat = Cat::where('slug', $catSlug)->first();
        $pc = $cat ? $user->playerCats()->where('cat_id', $cat->id)->first() : null;
        if (! $pc || $pc->status !== 'bonded') {
            throw new GameRuleException('cat_not_bonded', 'Only cats that live in your yard can be named or given a bed.');
        }

        return $pc;
    }

    public function rename(User $user, string $catSlug, string $name): PlayerCat
    {
        $pc = $this->bonded($user, $catSlug);
        $clean = $this->names->clean($name);
        if ($clean === null) {
            throw new GameRuleException('name_not_allowed', 'Please pick another name.');
        }
        $pc->forceFill(['name' => $clean])->save();

        return $pc;
    }

    /** Which item type each dress-up slot takes. */
    public const SLOTS = ['head' => 'accessory', 'neck' => 'clothing'];

    /** Put an owned head or neck item on a resident (null takes it off); the old one goes back to the inventory. */
    public function wear(User $user, string $catSlug, string $slot, ?string $itemSlug): PlayerCat
    {
        return DB::transaction(function () use ($user, $catSlug, $slot, $itemSlug) {
            User::whereKey($user->id)->lockForUpdate()->first(); // lock order: user, then player_cats
            $pc = PlayerCat::whereKey($this->bonded($user, $catSlug)->id)->lockForUpdate()->first();
            if ($pc->status !== 'bonded') {
                throw new GameRuleException('cat_not_bonded', 'Only cats that live in your yard can be dressed.');
            }
            $column = "{$slot}_item_id";
            $item = null;
            if ($itemSlug !== null) {
                $item = Item::where('slug', $itemSlug)->where('type', self::SLOTS[$slot])->first();
                if (! $item) {
                    throw new GameRuleException('wrong_slot', 'That does not go there.');
                }
                if ($pc->{$column} === $item->id) {
                    return $pc;
                }
                $this->inventory->take($user, $item);
            }
            if ($pc->{$column} !== null) {
                $this->inventory->add($user, Item::findOrFail($pc->{$column}));
            }
            $pc->forceFill([$column => $item?->id])->save();

            return $pc;
        });
    }

    /** A cat that leaves gives back what it wore. Caller saves $pc. */
    public function returnWorn(User $user, PlayerCat $pc): void
    {
        foreach (array_keys(self::SLOTS) as $slot) {
            $column = "{$slot}_item_id";
            if ($pc->{$column} !== null) {
                $this->inventory->add($user, Item::findOrFail($pc->{$column}));
                $pc->{$column} = null;
            }
        }
    }

    /** Puts a bed from the inventory under the cat; the old bed goes back to the inventory. */
    public function setBed(User $user, string $catSlug, ?string $bedSlug): PlayerCat
    {
        if ($bedSlug === null) {
            throw new GameRuleException('not_a_bed', 'A cat that lives here always has a bed.');
        }

        return DB::transaction(function () use ($user, $catSlug, $bedSlug) {
            User::whereKey($user->id)->lockForUpdate()->first(); // lock order: user, then player_cats
            $pc = PlayerCat::whereKey($this->bonded($user, $catSlug)->id)->lockForUpdate()->first();
            if ($pc->status !== 'bonded') { // left between the read and the lock
                throw new GameRuleException('cat_not_bonded', 'Only cats that live in your yard can be given a bed.');
            }
            $bed = null;
            if ($bedSlug !== null) {
                $bed = Item::where('slug', $bedSlug)->where('type', 'bed')->first();
                if (! $bed) {
                    throw new GameRuleException('not_a_bed', 'That is not a bed.');
                }
                $this->inventory->take($user, $bed);
            }
            if ($pc->bed_item_id !== null) {
                $this->inventory->add($user, Item::findOrFail($pc->bed_item_id));
            }
            $pc->forceFill(['bed_item_id' => $bed?->id])->save();

            return $pc;
        });
    }
}
