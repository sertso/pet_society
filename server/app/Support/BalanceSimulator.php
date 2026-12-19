<?php

namespace App\Support;

/**
 * Offline balance simulation of virtual players, using only config('porchlings').
 * It mirrors the server rules (rarity roll, cat pick, bonding table, gold drops, prices)
 * without touching the database, so the numbers can be tuned before players see them.
 *
 * Player model: plays `visits_per_day` visits a day, always feeds, buys the food whose
 * tier matches the cat when it can afford it (else the best food it can afford), buys
 * the cheapest unowned toy when gold allows (keeping a food reserve), and buys a bed for
 * each bonded cat. Daily decay is not simulated (the player logs in and feeds every day).
 */
class BalanceSimulator
{
    private array $cfg;

    private int $foodPack;

    public function __construct(array $config, private int $seed = 1, private int $foodReserve = 10)
    {
        $this->cfg = $config;
        $this->foodPack = (int) ($config['food_pack'] ?? 1);
    }

    /** @return array<string, mixed> one player's milestones (in visits) and economy totals */
    public function player(int $days, int $visitsPerDay): array
    {
        $rar = $this->cfg['rarities'];
        $tierOf = array_map(fn ($r) => $r['tier'], $rar);
        $foods = $this->cfg['catalog']['food'];
        $toysCfg = $this->cfg['catalog']['toy'];
        $beds = $this->cfg['catalog']['bed'];
        $bond = $this->cfg['bonding'];
        $k = $this->cfg['cat_pick']['bonding_k'];
        $fav = $this->cfg['cat_pick']['favorite_toy_bonus'];

        $cats = [];
        foreach ($this->cfg['cats'] as $slug => [$name, $rarity, $favToy]) {
            $cats[$slug] = ['rarity' => $rarity, 'fav' => $favToy, 'bonding' => 0.0, 'bonded' => false];
        }
        $gold = $this->cfg['wallet']['starting_gold'];
        $inv = $this->cfg['starter_items'];
        $toys = [];
        $firstBondCat = null;
        $m = ['first_seen' => [], 'first_bonded' => null, 'all_bonded' => null, 'bonded' => [], 'toys' => []];
        $earned = 0;
        $spentFood = 0;
        $spentToys = 0;
        $spentBeds = 0;
        $goldAtDay = [];

        $total = $days * $visitsPerDay;
        for ($v = 1; $v <= $total; $v++) {
            if ($v > 1 && ($v - 1) % $visitsPerDay === 0) {
                $goldAtDay[intdiv($v - 1, $visitsPerDay)] = $gold;
            }
            // Rarity roll with toy bonuses, over rarities that still have unbonded cats.
            $weights = [];
            foreach ($rar as $r => $c) {
                if (! $this->any($cats, fn ($cat) => $cat['rarity'] === $r && ! $cat['bonded'])) {
                    continue;
                }
                $bonus = 0.0;
                foreach ($toys as $t) {
                    $bonus += $toysCfg[$t]['odds_bonus'][$r] ?? 0;
                }
                $weights[$r] = $c['base_odds'] * (1 + $bonus);
            }
            if (! $weights) {
                continue; // everything bonded: nobody visits, gold stays
            }
            $rarity = $this->pick($weights);
            $cw = [];
            foreach ($cats as $slug => $cat) {
                if ($cat['rarity'] === $rarity && ! $cat['bonded']) {
                    $cw[$slug] = (1 + $k * $cat['bonding']) * (1 + (in_array($cat['fav'], $toys, true) ? $fav : 0));
                }
            }
            $slug = $this->pick($cw);
            $m['first_seen'][$rarity] ??= $v;
            $catTier = $tierOf[$rarity];

            // Choose food: matching tier if owned or affordable, else best owned/affordable.
            $food = null;
            foreach (array_reverse($foods, true) as $fs => $f) {
                if ($f['tier'] > $catTier) {
                    continue;
                }
                if (($inv[$fs] ?? 0) > 0) {
                    $food = $fs;
                    break;
                }
                if ($gold >= $f['gold']) { // buys one pack
                    $gold -= $f['gold'];
                    $spentFood += $f['gold'];
                    $inv[$fs] = ($inv[$fs] ?? 0) + $this->foodPack;
                    $food = $fs;
                    break;
                }
            }
            if ($food === null) {
                $m['stuck_visits'] = ($m['stuck_visits'] ?? 0) + 1;
                continue; // cannot feed: cat walks away (0 gold, no food: softlock)
            }
            $inv[$food]--;

            $diff = max(min(array_keys($bond['by_tier_diff'])), min(max(array_keys($bond['by_tier_diff'])), $foods[$food]['tier'] - $catTier));
            $change = (float) $bond['by_tier_diff'][$diff];
            $firstBondCat ??= $slug; // mirrors VisitService::isFirstBond: first cat ever fed
            if ($change > 0 && $firstBondCat === $slug) {
                $change *= $bond['first_bond_multiplier'];
            }
            $cats[$slug]['bonding'] = max($bond['min'], min($bond['max'], $cats[$slug]['bonding'] + $change));
            [$lo, $hi] = $rar[$rarity]['gold'];
            $drop = \App\Services\VisitService::goldDrop($this->rand($lo, $hi), $foods[$food]['tier'], $catTier, $this->cfg['gold_by_tier_diff']);
            $gold += $drop;
            $earned += $drop;

            if ($cats[$slug]['bonding'] >= $bond['bonded_at']) {
                $cats[$slug]['bonded'] = true;
                $m['first_bonded'] ??= $v;
                $m['bonded'][] = $rarity;
                if (count($m['bonded']) === count($cats)) {
                    $m['all_bonded'] = $v;
                }
                $bed = 'bed_'.$rarity;
                if (isset($beds[$bed]) && $gold - $beds[$bed]['gold'] >= $this->foodReserve) {
                    $gold -= $beds[$bed]['gold'];
                    $spentBeds += $beds[$bed]['gold'];
                }
            }

            // Buy the cheapest unowned toy, keeping a small food reserve.
            $unowned = array_diff_key($toysCfg, array_flip($toys));
            uasort($unowned, fn ($a, $b) => $a['gold'] <=> $b['gold']);
            $next = array_key_first($unowned);
            if ($next !== null && $gold - $toysCfg[$next]['gold'] >= $this->foodReserve) {
                $gold -= $toysCfg[$next]['gold'];
                $spentToys += $toysCfg[$next]['gold'];
                $toys[] = $next;
                $m['toys'][$next] = $v;
            }
        }

        $goldAtDay[$days] = $gold;

        return $m + [
            'earned' => $earned, 'spent_food' => $spentFood, 'spent_toys' => $spentToys,
            'spent_beds' => $spentBeds, 'gold_end' => $gold, 'gold_at_day' => $goldAtDay,
        ];
    }

    /** Run many players and summarise milestones as median days. */
    public function run(int $players, int $days, int $visitsPerDay): array
    {
        mt_srand($this->seed);
        $runs = [];
        for ($i = 0; $i < $players; $i++) {
            $runs[] = $this->player($days, $visitsPerDay);
        }
        $day = fn (?int $visit) => $visit === null ? null : round($visit / $visitsPerDay, 2);
        $summary = ['players' => $players, 'days' => $days, 'visits_per_day' => $visitsPerDay, 'first_seen_days' => []];
        foreach (array_keys($this->cfg['rarities']) as $r) {
            $summary['first_seen_days'][$r] = $this->stats(array_map(fn ($x) => $day($x['first_seen'][$r] ?? null), $runs));
        }
        $summary['first_bonded_days'] = $this->stats(array_map(fn ($x) => $day($x['first_bonded']), $runs));
        $summary['all_bonded_days'] = $this->stats(array_map(fn ($x) => $day($x['all_bonded'] ?? null), $runs));
        $summary['bonded_cats_at_end'] = $this->stats(array_map(fn ($x) => count($x['bonded']), $runs));
        foreach (array_keys($this->cfg['catalog']['toy']) as $t) {
            $summary['toy_bought_days'][$t] = $this->stats(array_map(fn ($x) => $day($x['toys'][$t] ?? null), $runs));
        }
        foreach ([1, 3, 7, 14, 30] as $d) {
            if ($d <= $days) {
                $summary['gold_on_day'][$d] = $this->stats(array_map(fn ($x) => $x['gold_at_day'][$d] ?? null, $runs));
            }
        }
        $summary['players_ever_stuck'] = round(count(array_filter($runs, fn ($x) => ($x['stuck_visits'] ?? 0) > 0)) / max(1, $players), 3);
        foreach (['earned', 'spent_food', 'spent_toys', 'spent_beds', 'gold_end'] as $key) {
            $summary['economy'][$key] = $this->stats(array_map(fn ($x) => $x[$key], $runs));
        }

        return $summary;
    }

    /** median, p10, p90 and the share of players that reached the value at all */
    private function stats(array $values): array
    {
        $reached = array_values(array_filter($values, fn ($v) => $v !== null));
        sort($reached);
        $n = count($reached);
        $q = fn (float $p) => $n ? $reached[min($n - 1, (int) floor($p * ($n - 1)))] : null;

        return ['p10' => $q(0.1), 'median' => $q(0.5), 'p90' => $q(0.9), 'reached' => count($values) ? round($n / count($values), 3) : 0];
    }

    private function any(array $items, callable $fn): bool
    {
        foreach ($items as $i) {
            if ($fn($i)) {
                return true;
            }
        }

        return false;
    }

    private function pick(array $weights): string
    {
        $r = mt_rand() / mt_getrandmax() * array_sum($weights);
        foreach ($weights as $key => $w) {
            $r -= $w;
            if ($r <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_last($weights);
    }

    private function rand(int $lo, int $hi): int
    {
        return mt_rand($lo, $hi);
    }
}
