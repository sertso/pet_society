<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\Item;
use App\Models\PlayerCat;
use App\Models\User;
use App\Support\RandomSource;
use Illuminate\Support\Facades\DB;

/** Once a day every resident cat leaves a small gift (config morning_gift). */
class MorningGift
{
    public function __construct(private Ledger $ledger, private Inventory $inventory, private RandomSource $random) {}

    /** Number of resident cats with a gift waiting; 0 when none (or claimed recently). */
    public function waiting(User $user): int
    {
        $last = $user->last_gift_at;
        if ($last && $last->diffInHours(now()) < (int) config('porchlings.morning_gift.cooldown_hours')) {
            return 0;
        }

        return $user->playerCats()->where('status', 'bonded')->count();
    }

    /** @return list<array{cat: string, gold: int, food: ?string, food_count: int}> */
    public function claim(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->waiting($user) === 0) {
                throw new GameRuleException('no_gift', 'No gift is waiting right now. Come back tomorrow.');
            }
            $cfg = config('porchlings.morning_gift');
            $foods = Item::where('type', 'food')->get()->keyBy('slug');
            $gifts = [];
            foreach ($user->playerCats()->where('status', 'bonded')->with('cat')->get() as $pc) {
                /** @var PlayerCat $pc */
                [$min, $max] = $cfg['gold'][$pc->cat->rarity];
                $gold = $this->random->int($min, $max);
                $this->ledger->credit($user, 'gold', $gold, 'gift', $pc);
                $food = null;
                if ($this->random->float() < (float) $cfg['food_chance']) {
                    $food = $foods->get('food_'.$pc->cat->rarity);
                    if ($food) {
                        $this->inventory->add($user, $food, (int) $cfg['food_count']);
                    }
                }
                $gifts[] = ['cat' => $pc->cat->slug, 'gold' => $gold, 'food' => $food?->slug, 'food_count' => $food ? (int) $cfg['food_count'] : 0];
            }
            $user->forceFill(['last_gift_at' => now(), 'last_gift_gold' => array_sum(array_column($gifts, 'gold'))])->save();

            return $gifts;
        });
    }
}
