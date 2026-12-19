<?php

use App\Support\BalanceSimulator;

it('runs deterministically from config and reports milestones', function () {
    $a = (new BalanceSimulator(config('porchlings'), 7))->run(20, 5, 36);
    $b = (new BalanceSimulator(config('porchlings'), 7))->run(20, 5, 36);

    expect($a)->toBe($b)
        ->and($a['first_seen_days']['common']['reached'])->toBe(1.0)
        ->and($a['economy']['earned']['median'])->toBeGreaterThan(0)
        ->and($a['first_bonded_days']['median'])->toBeLessThan(5);
});

it('never spends below zero gold', function () {
    $sim = new BalanceSimulator(config('porchlings'), 3);
    mt_srand(3);
    for ($i = 0; $i < 50; $i++) {
        $p = $sim->player(10, 36);
        expect($p['gold_end'])->toBeGreaterThanOrEqual(0)
            ->and($p['earned'] + config('porchlings.wallet.starting_gold'))
            ->toBe($p['spent_food'] + $p['spent_toys'] + $p['spent_beds'] + $p['gold_end']);
    }
});
