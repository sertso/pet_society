<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Bigger yard: the left side adds a food bowl, the right side adds bed spots. Gold only for now. */
class YardExpansion
{
    public const SIDES = ['left', 'right'];

    public function __construct(private Ledger $ledger) {}

    public function bowls(User $user): int
    {
        return (int) config('porchlings.yard.bowls') + $this->sum($user, 'bowls');
    }

    /** How many bonded cats can live in the yard. */
    public function bedSpots(User $user): int
    {
        return (int) config('porchlings.yard.bed_spots') + $this->sum($user, 'bed_spots');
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
