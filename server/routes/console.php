<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dev helper: put a specific cat in the newest player's yard (for screenshots and manual testing).
Illuminate\Support\Facades\Artisan::command('porchlings:dev-visit {cat}', function (string $cat) {
    $user = App\Models\User::latest('id')->firstOrFail();
    $catModel = App\Models\Cat::where('slug', $cat)->firstOrFail();
    $user->visits()->whereIn('status', ['arrived', 'fed'])->update(['status' => 'left', 'ended_at' => now()]);
    $user->visits()->create(['cat_id' => $catModel->id, 'status' => 'arrived', 'arrived_at' => now()]);
    $this->info("{$catModel->name} is visiting user {$user->id}.");
})->purpose('Dev only: start a visit with a chosen cat');

Artisan::command('porchlings:simulate {--players=1000} {--days=30} {--visits-per-day=36} {--seed=1} {--json}', function () {
    $sim = new \App\Support\BalanceSimulator(config('porchlings'), (int) $this->option('seed'));
    $s = $sim->run((int) $this->option('players'), (int) $this->option('days'), (int) $this->option('visits-per-day'));
    if ($this->option('json')) {
        $this->line(json_encode($s, JSON_PRETTY_PRINT));

        return;
    }
    $fmt = fn (array $x) => sprintf('median %s  (p10 %s, p90 %s)  reached %d%%', $x['median'] ?? '-', $x['p10'] ?? '-', $x['p90'] ?? '-', $x['reached'] * 100);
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
    foreach ($s['economy'] as $key => $x) {
        $this->line(str_pad($key, 28).$fmt($x));
    }
})->purpose('Balance simulation of virtual players using config/porchlings.php');
