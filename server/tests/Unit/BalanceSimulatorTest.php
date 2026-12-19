<?php

use App\Services\VisitService;
use App\Support\BalanceSimulator;

it('runs deterministically from config and every player finishes the MVP cats', function () {
    $a = (new BalanceSimulator(config('porchlings'), 7))->run(30, 60, 12);
    $b = (new BalanceSimulator(config('porchlings'), 7))->run(30, 60, 12);

    expect($a)->toBe($b)
        ->and($a['first_seen_days']['common']['reached'])->toBe(1.0)
        ->and($a['all_bonded_days']['reached'])->toBe(1.0)
        ->and($a['players_ever_stuck'])->toBe(0.0)
        ->and($a['gold_on_day'][30]['reached'])->toBe(1.0);
});

it('conserves gold and never goes negative', function () {
    $sim = new BalanceSimulator(config('porchlings'), 3);
    mt_srand(3);
    for ($i = 0; $i < 50; $i++) {
        $p = $sim->player(10, 36);
        expect($p['gold_end'])->toBeGreaterThanOrEqual(0)
            ->and($p['earned'] + config('porchlings.wallet.starting_gold'))
            ->toBe($p['spent_food'] + $p['spent_toys'] + $p['spent_beds'] + $p['gold_end']);
    }
});

it('uses the same bonding table as the game', function () {
    // The first-bond cat bonds in ceil(10 / (1 * 3)) = 4 matched meals, like VisitService.
    $svc = app(VisitService::class);
    expect($svc->bondingChange(1, 1, true))->toBe(3.0)
        ->and($svc->bondingChange(1, 1))->toBe(1.0);
    $c = config('porchlings');
    $c['cats'] = ['ginger_tabby' => ['Ginger', 'common', 'toy_yarn']];
    $c['rarities'] = ['common' => $c['rarities']['common']];
    mt_srand(1);
    $p = (new BalanceSimulator($c))->player(1, 10);
    expect($p['first_bonded'])->toBe(4);
});
