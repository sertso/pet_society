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

it('grows each side up to 3 times: bowls on the left, bed spots with a box on the right', function () {
    app(Ledger::class)->credit($this->user, 'gold', 5000, 'test'); // 6050
    foreach ([2, 3, 4] as $n) {
        ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])->assertOk()->assertJsonPath('expansion.bowls', $n);
    }
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'left'])->assertStatus(422)->assertJsonPath('error', 'already_expanded');
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'up'])->assertStatus(422);
    foreach ([2, 3, 4] as $n) {
        ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertOk()
            ->assertJsonPath('expansion.bed_spots', $n)->assertJsonPath('expansion.beds', $n); // a box comes with it
    }
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertStatus(422);

    ($this->api)()->getJson('/api/v1/state')
        ->assertJsonPath('expansion.left', true)->assertJsonPath('expansion.right', true)
        ->assertJsonPath('expansion.steps', ['left' => 3, 'right' => 3])->assertJsonPath('expansion.bed_room', 4)
        ->assertJsonPath('expansion.prices.left', 400);
    expect((int) $this->user->wallet()->value('gold'))->toBe(6050 - 3 * 400 - 3 * 600);
});

it('refuses an expansion the player cannot afford', function () {
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertOk(); // 1050 -> 450
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'food_legendary'])->assertOk(); // -> 100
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
    $this->user->forceFill(['bed_spots' => 4, 'yard_right' => true])->save(); // fully grown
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

    // Yard full: a bought bed alone opens no spot, and the right side can't grow any more.
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'bed_uncommon'])->assertOk();
    ($this->api)()->postJson('/api/v1/yard/expand', ['side' => 'right'])->assertStatus(422);
    $feed();
    expect($pc()->status)->toBe('visitor');
    // Letting a resident go frees its spot; the waiting cat moves in on the next feed.
    ($this->api)()->postJson('/api/v1/cats/'.$cats[0]->slug.'/release')->assertOk();
    $feed();
    expect($pc()->status)->toBe('bonded')->and($pc()->bed_item_id)->not->toBeNull();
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

it('keeps extra beds in the inventory and returns a released cat\'s bed', function () {
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'bed_common', 'quantity' => 4])->assertOk(); // no spot needed
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('expansion.beds', 5)->assertJsonPath('expansion.bed_spots', 1);

    $cat = Cat::orderBy('id')->first();
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $cat->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    ($this->api)()->getJson('/api/v1/state'); // takes a bed
    expect(PlayerCat::where('cat_id', $cat->id)->value('bed_item_id'))->not->toBeNull();

    ($this->api)()->postJson("/api/v1/cats/{$cat->slug}/release")->assertOk();
    expect(PlayerCat::where('cat_id', $cat->id)->value('bed_item_id'))->toBeNull();
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('expansion.beds', 5)->assertJsonPath('expansion.bed_spots', 1);
});

it('moves existing players to the step model without losing a resident', function () {
    $crowded = User::factory()->create(); // 5 residents from the old rules
    foreach (Cat::orderBy('id')->take(5)->get() as $cat) {
        PlayerCat::create(['user_id' => $crowded->id, 'cat_id' => $cat->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    }
    $crowded->forceFill(['bed_spots' => 8, 'yard_right' => true, 'yard_left' => true])->save();
    $many = User::factory()->create();
    $many->forceFill(['bed_spots' => 6, 'yard_right' => true])->save();
    $old = User::factory()->create();
    $paid = User::factory()->create(); // bought the right side but never opened a spot
    $paid->forceFill(['yard_right' => true])->save();
    $m = require database_path('migrations/2026_12_19_000011_expansion_steps.php');
    $m->down();
    $m->up();
    expect(User::find($crowded->id))->bed_spots->toBe(5)->yard_left_steps->toBe(1)
        ->and(User::find($many->id))->bed_spots->toBe(4)
        ->and(User::find($old->id))->bed_spots->toBe(1)->yard_right->toBeFalse()
        ->and(User::find($paid->id))->bed_spots->toBe(2)->yard_right->toBeTrue();
});

it('gives players from before beds-as-items a bed for each resident and a starter bed', function () {
    $rare = Cat::where('rarity', 'rare')->first();
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $rare->id, 'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    $this->user->inventory()->delete(); // an old player: no beds anywhere
    $old = User::factory()->create();

    (require database_path('migrations/2026_12_19_000006_give_existing_players_a_bed.php'))->up();

    expect(PlayerCat::where('cat_id', $rare->id)->first()->bed_item_id)
        ->toBe(\App\Models\Item::where('slug', 'bed_rare')->value('id'));
    $bed = \App\Models\Item::where('slug', 'bed_common')->value('id');
    expect(\Illuminate\Support\Facades\DB::table('inventory')->where('user_id', $old->id)->where('item_id', $bed)->value('count'))->toBe(1)
        ->and(\Illuminate\Support\Facades\DB::table('inventory')->where('user_id', $this->user->id)->count())->toBe(0);
});
