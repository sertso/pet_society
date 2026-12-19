<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\AdReward;
use App\Models\Item;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Opt-in rewarded ads, the game's only income. The player starts a view (we hand the client an id
 * for AdMob's SSV custom_data); the reward is granted only when AdMob's signed callback arrives.
 * Rewards: gold, the morning gift's gold once more, or a blueprint token. Each has a daily cap (UTC).
 */
class AdRewards
{
    public const PLACEMENTS = ['gold', 'gift_double', 'token', 'visit_double'];

    public function __construct(private Ledger $ledger, private Crafting $crafting) {}

    public function enabled(): bool
    {
        return (bool) config('porchlings.ads.enabled');
    }

    /** Test servers only: grant without SSV. Never in production, whatever ADS_FAKE says. */
    public function fake(): bool
    {
        return $this->enabled() && (bool) config('porchlings.ads.fake') && ! app()->isProduction();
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
            'fake' => $this->fake(),
            'gold' => ['left' => $this->left($user, 'gold'), 'daily' => (int) $cfg['gold']['daily'], 'gold' => (int) $cfg['gold']['gold']],
            'gift_double' => ['left' => $giftGold > 0 ? $this->left($user, 'gift_double') : 0, 'daily' => (int) $cfg['gift_double']['daily'], 'gold' => $giftGold],
            // Also needs a chosen blueprint; the client shows it only then.
            'token' => ['left' => $this->left($user, 'token'), 'daily' => (int) $cfg['token']['daily']],
            // Offered per coin: see doubleOffer().
            'visit_double' => ['left' => $this->left($user, 'visit_double'), 'daily' => (int) $cfg['visit_double']['daily']],
        ];
    }

    /** The player tapped "watch": returns the id the client passes to AdMob as SSV custom data. */
    public function start(User $user, string $placement, ?int $visitId = null): AdReward
    {
        if (! $this->enabled()) {
            throw new GameRuleException('ads_off', 'Videos are not available right now.');
        }
        $ad = new AdReward(['user_id' => $user->id, 'placement' => $placement, 'visit_id' => $placement === 'visit_double' ? $visitId : null]);
        $this->assertCanGrant($user, $ad);
        // Earlier open views stay valid (a callback may still be on its way); the cap is checked again at grant.
        $ad->save();

        return $ad;
    }

    /** After a coin is collected: the "x2" offer for it, or null when it is not on offer. */
    public function doubleOffer(User $user, Visit $visit): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        try {
            $this->assertCanGrant($user, new AdReward(['placement' => 'visit_double', 'visit_id' => $visit->id]));
        } catch (GameRuleException) {
            return null;
        }

        return ['visit_id' => $visit->id, 'gold' => (int) $visit->gold_left, 'left' => $this->left($user, 'visit_double')];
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
                $this->assertCanGrant($user, $ad);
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
            'visit_double' => $this->credit($user, (int) Visit::whereKey($ad->visit_id)->value('gold_left'), $ad),
        };
    }

    private function credit(User $user, int $gold, AdReward $ad): array
    {
        // Ledger sources have numeric ids and this view's id is a ULID, so the link is kept on the view.
        $entry = $this->ledger->credit($user, 'gold', $gold, 'ad');

        return ['gold' => $gold, 'ledger_id' => $entry->id];
    }

    private function assertCanGrant(User $user, AdReward $ad): void
    {
        $placement = $ad->placement;
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new GameRuleException('ad_unknown', 'There is no such video reward.');
        }
        if ($this->left($user, $placement) <= 0) {
            throw new GameRuleException('ad_cap', 'That is all the videos for today. Come back tomorrow!');
        }
        if ($placement === 'gift_double' && $this->giftGold($user) <= 0) {
            throw new GameRuleException('no_gift', 'Open your cats\' gifts first.');
        }
        if ($placement === 'visit_double' && ! $this->doubleableVisit($user, $ad)) {
            throw new GameRuleException('not_doubleable', 'That coin can\'t be doubled.');
        }
        if ($placement === 'token' && ! $this->blueprintSlug($user)) {
            throw new GameRuleException('no_blueprint', 'Pick something to make first.');
        }
    }

    /** A coin of a rare-enough cat, collected moments ago, not doubled yet. */
    private function doubleableVisit(User $user, AdReward $ad): bool
    {
        $cfg = config('porchlings.ads.placements.visit_double');
        $visit = $ad->visit_id ? Visit::with('cat:id,rarity')->whereKey($ad->visit_id)->where('user_id', $user->id)->first() : null;
        if (! $visit || $visit->status !== 'collected' || ! $visit->ended_at || (int) $visit->gold_left <= 0
            || ! in_array($visit->cat?->rarity, $cfg['rarities'], true)
            // The window is judged when the player tapped "watch", not when the video's callback lands.
            || $visit->ended_at->diffInMinutes($ad->created_at ?? now()) > (int) $cfg['minutes']) {
            return false;
        }

        return ! AdReward::where('visit_id', $visit->id)->where('status', 'granted')->exists();
    }

    /** The chosen blueprint, if it is still one that can be made. */
    private function blueprintSlug(User $user): ?string
    {
        $slug = $user->blueprint_item_id ? Item::whereKey($user->blueprint_item_id)->value('slug') : null;

        return $slug && array_key_exists($slug, config('porchlings.blueprints.items')) ? $slug : null;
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

        return $doubled ? 0 : (int) $user->last_gift_gold;
    }
}
