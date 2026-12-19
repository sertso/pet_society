<?php

use App\Models\Cat;
use App\Models\PlayerCat;
use App\Models\User;
use App\Services\Ledger;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);
    app(Ledger::class)->credit($this->user, 'gold', 1000, 'test');
});

it('sells each side once for gold and reports it in state', function () {
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])
        ->assertOk()->assertJsonPath('gold', 650)->assertJsonPath('expansion.bowls', 2);
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])
        ->assertStatus(422)->assertJsonPath('error', 'already_expanded');
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'up'])->assertStatus(422);
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])
        ->assertOk()->assertJsonPath('gold', 50)->assertJsonPath('expansion.bed_spots', 12);

    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('expansion.left', true)
        ->assertJsonPath('expansion.right', true)->assertJsonPath('expansion.prices.left', 400);
});

it('refuses an expansion the player cannot afford', function () {
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertOk(); // 1050 -> 450
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'food_legendary'])->assertOk(); // -> 380
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])->assertStatus(422);
    expect($this->user->fresh()->yard_left)->toBeFalse();
});

it('has one visitor per bowl, each a different cat at its own bowl', function () {
    fakeRandom(floats: [0.0, 0.0, 0.0, 0.0], ints: []);
    expect(($this->api)()->postJson('/api/v1/yard/tick')->json('visits'))->toHaveCount(1);
    Carbon::setTestNow(now()->addMinute());
    expect(($this->api)()->postJson('/api/v1/yard/tick')->json('visits'))->toHaveCount(1); // one bowl only

    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])->assertOk();
    $visits = ($this->api)()->postJson('/api/v1/yard/tick')->json('visits');
    expect($visits)->toHaveCount(2)
        ->and($visits[0]['cat'])->not->toBe($visits[1]['cat'])
        ->and(array_column($visits, 'bowl'))->toBe([0, 1]);
    ($this->api)()->getJson('/api/v1/state')->assertJsonCount(2, 'visits');
});

it('lets a cat move in only when a bed spot is free', function () {
    $cats = Cat::orderBy('id')->get();
    foreach ($cats->take(6) as $cat) {
        PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $cat->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    }
    $seventh = $cats[6];
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $seventh->id, 'status' => 'visitor', 'bonding' => 9.5, 'visits_count' => 9]);
    $food = 'food_'.$seventh->rarity;
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => $food, 'quantity' => 2])->assertOk();

    $feed = function () use ($seventh, $food) {
        $visit = $this->user->visits()->create(['cat_id' => $seventh->id, 'status' => 'arrived', 'arrived_at' => now()]);
        ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit->id, 'food' => $food])->assertOk();
        $visit->forceFill(['status' => 'collected'])->save();
    };
    $pc = fn () => PlayerCat::where('user_id', $this->user->id)->where('cat_id', $seventh->id)->first();

    $feed();
    expect($pc()->status)->toBe('visitor')->and($pc()->bonding)->toEqual(10.0);

    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertOk();
    $feed();
    expect($pc()->status)->toBe('bonded');
});
