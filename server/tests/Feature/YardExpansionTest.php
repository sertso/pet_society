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
        ->assertOk()->assertJsonPath('gold', 50)->assertJsonPath('expansion.bed_room', 8);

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

it('lets a cat move in only when it has a bed and the bed fits in the yard', function () {
    $cats = Cat::orderBy('id')->get();
    $bed = App\Models\Item::where('slug', 'bed_common')->first();
    foreach ($cats->take(4) as $cat) {
        PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $cat->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    }
    app(App\Services\Inventory::class)->add($this->user, $bed, 3); // 1 starter + 3 = 4 beds, all used
    $seventh = $cats[6];
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $seventh->id, 'status' => 'visitor', 'bonding' => 9.5, 'visits_count' => 9]);
    $food = 'food_'.$seventh->rarity;
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => $food, 'quantity' => 3])->assertOk();

    $feed = function () use ($seventh, $food) {
        $visit = $this->user->visits()->create(['cat_id' => $seventh->id, 'status' => 'arrived', 'arrived_at' => now()]);
        ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit->id, 'food' => $food])->assertOk();
        $visit->forceFill(['status' => 'collected'])->save();
    };
    $pc = fn () => PlayerCat::where('user_id', $this->user->id)->where('cat_id', $seventh->id)->first();

    $feed();
    expect($pc()->status)->toBe('visitor')->and($pc()->bonding)->toEqual(10.0);

    // Yard full of beds: no 5th bed until the right side is open; then buy one and it moves in.
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'bed_common'])->assertStatus(422)->assertJsonPath('error', 'no_bed_room');
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertOk();
    $feed();
    expect($pc()->status)->toBe('visitor'); // room, but no bed yet
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'bed_common'])->assertOk();
    $feed();
    expect($pc()->status)->toBe('bonded')->and($pc()->bed_item_id)->toBe($bed->id);
});

it('lets the player release a resident so a waiting cat moves in, or costs the waiting cat 1 bonding', function () {
    $cats = Cat::orderBy('id')->get();
    foreach ($cats->take(1) as $cat) { // the starter bed is taken by this cat on /state
        PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $cat->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    }
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('expansion.bed_spots', 1);
    [$a, $b] = [$cats[6], $cats[7]];
    foreach ([$a, $b] as $cat) {
        PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $cat->id, 'status' => 'visitor', 'bonding' => 10, 'visits_count' => 9]);
    }
    $pc = fn ($cat) => PlayerCat::where('user_id', $this->user->id)->where('cat_id', $cat->id)->first();

    // Not now: collecting the coin sends it home with 1 bonding less.
    $visit = $this->user->visits()->create(['cat_id' => $b->id, 'status' => 'fed', 'arrived_at' => now(), 'gold_left' => 3]);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit->id])->assertOk();
    expect($pc($b)->status)->toBe('visitor')->and($pc($b)->bonding)->toEqual(9.0);

    // Let the first resident go for cat A: A moves in, the resident leaves with low bonding.
    $first = $cats[0];
    ($this->api)()->postJson("/api/v1/cats/{$first->slug}/release", ['for' => $a->slug])
        ->assertOk()->assertJsonPath('moved_in', $a->slug);
    expect($pc($a)->status)->toBe('bonded')
        ->and($pc($a)->bed_item_id)->not->toBeNull() // took the freed bed
        ->and($pc($first)->status)->toBe('left')
        ->and($pc($first)->bonding)->toEqual(4.0);

    // Only bonded cats can be released, and only a waiting cat can take the bed.
    ($this->api)()->postJson("/api/v1/cats/{$first->slug}/release")->assertStatus(422);
    ($this->api)()->postJson("/api/v1/cats/{$a->slug}/release", ['for' => $cats[2]->slug])->assertStatus(422);
    expect($pc($a)->status)->toBe('bonded'); // rolled back
});
