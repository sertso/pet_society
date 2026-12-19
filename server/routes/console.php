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
