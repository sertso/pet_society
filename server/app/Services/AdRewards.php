<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\AdReward;
use App\Models\Item;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Opt-in rewarded ads, the game's only income. The player starts a view (we hand the client an id
 * for AdMob's SSV custom_data); the reward is granted only when AdMob's signed callback arrives.
 * Rewards: gold, the morning gift's gold once more, or a blueprint token. Each has a daily cap (UTC).
 */
class AdRewards
{
    public const PLACEMENTS = ['gold', 'gift_double', 'token'];

    public function __construct(private Ledger $ledger, private Crafting $crafting) {}

    public function enabled(): bool
    {
        return (bool) config('porchlings.ads.enabled');
    }

    /** What the player can watch right now; null when ads are off. */
    public function offers(User $user): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $cfg = config('porchlings.ads.placements');
        $giftGold = $this->giftGold($user);

        return [
            'fake' => (bool) config('porchlings.ads.fake'),
            'gold' => ['left' => $this->left($user, 'gold'), 'gold' => (int) $cfg['gold']['gold']],
            'gift_double' => ['left' => $giftGold > 0 ? $this->left($user, 'gift_double') : 0, 'gold' => $giftGold],
            'token' => ['left' => $this->left($user, 'token')], // needs a chosen blueprint too
        ];
    }

    /** The player tapped "watch": returns the id the client passes to AdMob as SSV custom data. */
    public function start(User $user, string $placement): AdReward
    {
        if (! $this->enabled()) {
            throw new GameRuleException('ads_off', 'Videos are not available right now.');
        }
        $this->assertCanGrant($user, $placement);
        // One open view per placement: starting again drops the previous one.
        AdReward::where('user_id', $user->id)->where('placement', $placement)->where('status', 'pending')->update(['status' => 'refused']);

        return AdReward::create(['user_id' => $user->id, 'placement' => $placement]);
    }

    /** Called after a verified view (SSV callback, or the fake path on test servers). Idempotent. */
    public function grant(AdReward $ad, ?string $transactionId): AdReward
    {
        return DB::transaction(function () use ($ad, $transactionId) {
            $user = User::whereKey($ad->user_id)->lockForUpdate()->firstOrFail();
            $ad = AdReward::whereKey($ad->id)->lockForUpdate()->firstOrFail();
            if ($ad->status !== 'pending') {
                return $ad;
            }
            $stale = $ad->created_at->diffInMinutes(now()) > (int) config('porchlings.ads.pending_minutes');
            try {
                if ($stale) {
                    throw new GameRuleException('ad_expired');
                }
                $this->assertCanGrant($user, $ad->placement);
                $reward = $this->apply($user, $ad);
            } catch (GameRuleException $e) {
                $ad->forceFill(['status' => 'refused', 'transaction_id' => $transactionId, 'reward' => ['error' => $e->codeName]])->save();

                return $ad;
            }
            $ad->forceFill(['status' => 'granted', 'transaction_id' => $transactionId, 'reward' => $reward, 'granted_at' => now()])->save();

            return $ad;
        });
    }

    private function apply(User $user, AdReward $ad): array
    {
        $cfg = config('porchlings.ads.placements');

        return match ($ad->placement) {
            'gold' => $this->credit($user, (int) $cfg['gold']['gold'], $ad),
            'gift_double' => $this->credit($user, $this->giftGold($user), $ad),
            'token' => $this->crafting->addToken($user, Item::findOrFail($user->blueprint_item_id)),
        };
    }

    private function credit(User $user, int $gold, AdReward $ad): array
    {
        $this->ledger->credit($user, 'gold', $gold, 'ad', $ad);

        return ['gold' => $gold];
    }

    private function assertCanGrant(User $user, string $placement): void
    {
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new GameRuleException('ad_unknown', 'There is no such video reward.');
        }
        if ($this->left($user, $placement) <= 0) {
            throw new GameRuleException('ad_cap', 'That is all the videos for today. Come back tomorrow!');
        }
        if ($placement === 'gift_double' && $this->giftGold($user) <= 0) {
            throw new GameRuleException('no_gift', 'Open your cats\' gifts first.');
        }
        if ($placement === 'token' && ! $user->blueprint_item_id) {
            throw new GameRuleException('no_blueprint', 'Pick something to make first.');
        }
    }

    private function left(User $user, string $placement): int
    {
        $used = AdReward::where('user_id', $user->id)->where('placement', $placement)->where('status', 'granted')
            ->where('granted_at', '>=', now('UTC')->startOfDay())->count();

        return max(0, (int) config("porchlings.ads.placements.{$placement}.daily") - $used);
    }

    /** Gold from the last morning gift, if it is still today's and was not doubled yet; else 0. */
    private function giftGold(User $user): int
    {
        $at = $user->last_gift_at;
        if (! $at || $at->diffInHours(now()) >= (int) config('porchlings.morning_gift.cooldown_hours')) {
            return 0;
        }
        $doubled = AdReward::where('user_id', $user->id)->where('placement', 'gift_double')->where('status', 'granted')
            ->where('granted_at', '>=', $at)->exists();
        if ($doubled) {
            return 0;
        }

        return (int) LedgerEntry::where('user_id', $user->id)->where('reason', 'gift')
            ->where('created_at', '>=', $at->copy()->subMinute())->sum('amount');
    }
}
