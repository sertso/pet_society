<?php

use App\Models\Cat;
use App\Models\PlayerCat;
use App\Models\User;
use Database\Seeders\CatalogSeeder;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);
});

it('creates a guest with gold and starter food', function () {
    ($this->api)()->getJson('/api/v1/state')
        ->assertOk()
        ->assertJsonPath('wallet.gold', 50)
        ->assertJsonPath('inventory.0.item', 'food_common')
        ->assertJsonPath('inventory.0.count', 5)
        ->assertJsonPath('visit', null);
});

it('runs a full visit: arrive, feed, collect', function () {
    // float 0.0 picks the first rarity (common) and the first common cat; int 2 = gold left.
    fakeRandom(floats: [0.0, 0.0], ints: [2]);

    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->assertOk()->json('visit');
    expect($visit['rarity'])->toBe('common')->and($visit['status'])->toBe('arrived');

    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common'])
        ->assertOk()
        ->assertJsonPath('visit.status', 'fed')
        ->assertJsonPath('visit.gold_left', 2)
        ->assertJsonPath('visit.bonding_change', 3); // equal tier (+1) x first bond (3)

    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit['id']])
        ->assertOk()->assertJsonPath('gold', 52)->assertJsonPath('collected', 2);

    $cat = Cat::where('slug', $visit['cat'])->first();
    expect(PlayerCat::where('user_id', $this->user->id)->where('cat_id', $cat->id)->value('bonding'))->toEqual(3.0);
});

it('cannot collect twice or feed food the player does not have', function () {
    fakeRandom(floats: [0.0, 0.0], ints: [1]);
    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->json('visit');

    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_legendary'])
        ->assertStatus(422)->assertJsonPath('error', 'not_in_inventory');

    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common'])->assertOk();
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit['id']])->assertOk();
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit['id']])
        ->assertStatus(422)->assertJsonPath('error', 'nothing_to_collect');
});

it('ignores amounts sent by the client', function () {
    fakeRandom(floats: [0.0, 0.0], ints: [1]);
    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->json('visit');
    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common', 'gold' => 9999])->assertOk();
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit['id'], 'amount' => 9999])
        ->assertOk()->assertJsonPath('gold', 51);
});

it('waits between visitors and keeps the same visitor until it ends', function () {
    fakeRandom(floats: [0.0, 0.0], ints: [1]);
    $first = ($this->api)()->postJson('/api/v1/yard/tick')->json('visit');
    expect(($this->api)()->postJson('/api/v1/yard/tick')->json('visit.id'))->toBe($first['id']);

    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $first['id'], 'food' => 'food_common']);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $first['id']]);
    ($this->api)()->postJson('/api/v1/yard/tick')->assertJsonPath('visit', null);

    $this->travel(config('porchlings.visits.interval_seconds') + 1)->seconds();
    expect(($this->api)()->postJson('/api/v1/yard/tick')->json('visit.id'))->not->toBe($first['id']);
});

it('lets an unfed visitor walk away after its patience runs out', function () {
    fakeRandom(floats: [0.0, 0.0]);
    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->json('visit');
    $this->travel(config('porchlings.visits.patience_seconds') + 1)->seconds();

    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('visit', null);
    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common'])
        ->assertStatus(422)->assertJsonPath('error', 'visit_not_waiting');
});

it('does not let one player touch another player\'s visit', function () {
    fakeRandom(floats: [0.0, 0.0]);
    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->json('visit');
    $other = $this->postJson('/api/v1/auth/guest')->json('token');
    app('auth')->forgetGuards(); // the test app caches the first user; a real request would not

    $this->withToken($other)->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common'])
        ->assertNotFound();
});

it('gives the first-bond boost to one cat only', function () {
    $svc = app(\App\Services\VisitService::class);
    $cats = Cat::where('rarity', 'common')->take(2)->get();
    app(\App\Services\Inventory::class)->add($this->user, \App\Models\Item::where('slug', 'food_common')->first(), 5);
    $feed = function (Cat $cat) use ($svc) {
        $v = $this->user->visits()->create(['cat_id' => $cat->id, 'status' => 'arrived', 'arrived_at' => now()]);
        fakeRandom(ints: [1]);

        return $svc->feed($this->user->fresh(), $v, \App\Models\Item::where('slug', 'food_common')->first())->bonding_change;
    };
    expect($feed($cats[0]))->toEqual(3.0)
        ->and($feed($cats[1]))->toEqual(1.0)
        ->and($feed($cats[0]))->toEqual(3.0);
});

it('bonds a cat at 10 and caps bonding there', function () {
    $svc = app(\App\Services\VisitService::class);
    $cat = Cat::where('rarity', 'common')->first();
    $food = \App\Models\Item::where('slug', 'food_legendary')->first();
    app(\App\Services\Inventory::class)->add($this->user, $food, 5);
    for ($i = 0; $i < 3; $i++) {
        $v = $this->user->visits()->create(['cat_id' => $cat->id, 'status' => 'arrived', 'arrived_at' => now()]);
        fakeRandom(ints: [1]);
        $svc->feed($this->user->fresh(), $v, $food);
    }
    $pc = PlayerCat::where('user_id', $this->user->id)->where('cat_id', $cat->id)->first();
    expect($pc->bonding)->toEqual(10.0)->and($pc->status)->toBe('bonded');
});

it('pays less gold when a rare cat gets cheap food, but more than a common cat', function () {
    expect(App\Services\VisitService::goldDrop(100, 5, 5, config('porchlings.gold_by_tier_diff')))->toBe(100)
        ->and(App\Services\VisitService::goldDrop(100, 1, 5, config('porchlings.gold_by_tier_diff')))->toBe(20)
        ->and(App\Services\VisitService::goldDrop(100, 3, 4, config('porchlings.gold_by_tier_diff')))->toBe(60)
        ->and(App\Services\VisitService::goldDrop(10, 5, 1, config('porchlings.gold_by_tier_diff')))->toBe(10)
        ->and(App\Services\VisitService::goldDrop(1, 1, 5, config('porchlings.gold_by_tier_diff')))->toBe(1);

    // Legendary cat fed kibble: 80-120 x 0.2 = 16-24, still above a common's 1-3.
    $cat = App\Models\Cat::where('rarity', 'legendary')->first();
    fakeRandom(floats: [], ints: [100]);
    $visit = $this->user->visits()->create(['cat_id' => $cat->id, 'status' => 'arrived', 'arrived_at' => now()]);
    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit->id, 'food' => 'food_common'])
        ->assertOk()->assertJsonPath('visit.gold_left', 20);
});
