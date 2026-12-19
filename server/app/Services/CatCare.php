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
    public function __construct(private Inventory $inventory, private NameFilter $names) {}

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

    /** Puts a bed from the inventory under the cat; the old bed goes back to the inventory. */
    public function setBed(User $user, string $catSlug, ?string $bedSlug): PlayerCat
    {
        return DB::transaction(function () use ($user, $catSlug, $bedSlug) {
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
