<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dev helper: put a specific cat in the newest player's yard (for screenshots and manual testing).
// Dev-only helpers: never registered in production.
if (! app()->isProduction()) {
Illuminate\Support\Facades\Artisan::command('porchlings:dev-visit {cat} {--bowl=0}', function (string $cat) {
    $user = App\Models\User::latest('id')->firstOrFail();
    $catModel = App\Models\Cat::where('slug', $cat)->firstOrFail();
    $bowl = (int) $this->option('bowl');
    $user->visits()->whereIn('status', ['arrived', 'fed'])->where('bowl', $bowl)->update(['status' => 'left', 'ended_at' => now()]);
    $user->visits()->create(['cat_id' => $catModel->id, 'status' => 'arrived', 'arrived_at' => now(), 'bowl' => $bowl]);
    $this->info("{$catModel->name} is visiting user {$user->id}.");
})->purpose('Dev only: start a visit with a chosen cat');

Artisan::command('porchlings:simulate {--players=1000} {--days=30} {--visits-per-day=36} {--seed=1} {--reserve=10} {--set=*} {--json}', function () {
    $config = config('porchlings');
    foreach ($this->option('set') as $pair) { // e.g. --set=bonding.first_bond_multiplier=1
        [$key, $value] = explode('=', $pair, 2);
        data_set($config, $key, is_numeric($value) ? $value + 0 : $value);
    }
    $sim = new \App\Support\BalanceSimulator($config, (int) $this->option('seed'), (int) $this->option('reserve'));
    $s = $sim->run((int) $this->option('players'), (int) $this->option('days'), (int) $this->option('visits-per-day'));
    if ($this->option('json')) {
        $this->line(json_encode($s, JSON_PRETTY_PRINT));

        return;
    }
    $fmt = fn (array $x) => sprintf('median %s  (p10 %s, p90 %s)  reached %s%%', $x['median'] ?? '-', $x['p10'] ?? '-', $x['p90'] ?? '-', round($x['reached'] * 100, 1));
    $this->info("{$s['players']} players, {$s['days']} days, {$s['visits_per_day']} visits/day");
    foreach ($s['first_seen_days'] as $r => $x) {
        $this->line(str_pad("first $r (days)", 28).$fmt($x));
    }
    $this->line(str_pad('first bonded cat (days)', 28).$fmt($s['first_bonded_days']));
    $this->line(str_pad('all 15 bonded (days)', 28).$fmt($s['all_bonded_days']));
    $this->line(str_pad('bonded cats at end', 28).$fmt($s['bonded_cats_at_end']));
    foreach ($s['toy_bought_days'] as $t => $x) {
        $this->line(str_pad("bought $t (days)", 28).$fmt($x));
    }
    foreach ($s['gold_on_day'] as $d => $x) {
        $this->line(str_pad("gold on day $d", 28).$fmt($x));
    }
    $this->line(str_pad('players ever out of gold+food', 28).($s['players_ever_stuck'] * 100).'%');
    foreach ($s['economy'] as $key => $x) {
        $this->line(str_pad($key, 28).$fmt($x));
    }
})->purpose('Balance simulation of virtual players using config/porchlings.php');

Illuminate\Support\Facades\Artisan::command('porchlings:dev-bond {cat}', function (string $cat) {
    $user = App\Models\User::latest('id')->firstOrFail();
    $catModel = App\Models\Cat::where('slug', $cat)->firstOrFail();
    App\Models\PlayerCat::updateOrCreate(
        ['user_id' => $user->id, 'cat_id' => $catModel->id],
        ['bonding' => config('porchlings.bonding.bonded_at'), 'status' => 'bonded', 'visits_count' => 10],
    );
    $user->forceFill(['last_fed_at' => $user->last_fed_at ?? now()])->save();
    $this->info("{$catModel->name} now lives in user {$user->id}'s yard.");
})->purpose('Dev only: make a cat bonded for the latest user');

Illuminate\Support\Facades\Artisan::command('porchlings:dev-gold {amount}', function (int $amount) {
    $user = App\Models\User::latest('id')->firstOrFail();
    app(App\Services\Ledger::class)->credit($user, 'gold', $amount, 'dev');
    $this->info("User {$user->id} got {$amount} gold.");
})->purpose('Dev only: give the latest user gold through the ledger');
}
