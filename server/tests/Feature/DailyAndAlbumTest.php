<?php

use App\Models\Cat;
use App\Models\PlayerCat;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);
    $this->bond = fn (string $slug, float $bonding = 10) => PlayerCat::create([
        'user_id' => $this->user->id, 'cat_id' => Cat::where('slug', $slug)->value('id'),
        'status' => 'bonded', 'bonding' => $bonding, 'visits_count' => 10,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

it('gives one morning gift per resident cat once a day', function () {
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('gifts_waiting', 0); // nobody lives here yet
    ($this->api)()->postJson('/api/v1/gifts/claim')->assertStatus(422)->assertJsonPath('error', 'no_gift');

    $common = Cat::where('rarity', 'common')->first();
    $rare = Cat::where('rarity', 'rare')->first();
    ($this->bond)($common->slug);
    ($this->bond)($rare->slug);
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('gifts_waiting', 2);

    // Common: 3 gold, no food. Rare: 8 gold and 2 drumsticks.
    fakeRandom(floats: [0.9, 0.1], ints: [3, 8]);
    $res = ($this->api)()->postJson('/api/v1/gifts/claim')->assertOk()->assertJsonPath('gold', 50 + 3 + 8);
    expect(collect($res->json('gifts'))->firstWhere('cat', $rare->slug))
        ->toMatchArray(['gold' => 8, 'food' => 'food_rare', 'food_count' => 2]);
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('gifts_waiting', 0)
        ->assertJsonFragment(['item' => 'food_rare', 'count' => 2]);
    ($this->api)()->postJson('/api/v1/gifts/claim')->assertStatus(422);
    $rows = \App\Models\LedgerEntry::where('user_id', $this->user->id)->where('reason', 'gift')->get();
    expect($rows)->toHaveCount(2)->and($rows->sum('amount'))->toBe(11);

    Carbon::setTestNow(now()->addHours(20));
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('gifts_waiting', 2);
});

it('lets petting win back a little bonding once a day, only for resident cats', function () {
    $cat = Cat::where('rarity', 'common')->first();
    ($this->bond)($cat->slug, 7);

    ($this->api)()->postJson("/api/v1/cats/{$cat->slug}/pet")->assertOk()
        ->assertJsonPath('gained', 0.5)->assertJsonPath('bonding', 7.5);
    ($this->api)()->postJson("/api/v1/cats/{$cat->slug}/pet")->assertOk()->assertJsonPath('gained', 0); // spamming gives nothing

    Carbon::setTestNow(now()->addHours(21));
    ($this->api)()->postJson("/api/v1/cats/{$cat->slug}/pet")->assertJsonPath('bonding', 8);

    // Never above the maximum; visitors can't be petted for bonding.
    $full = Cat::where('rarity', 'uncommon')->first();
    ($this->bond)($full->slug, 10);
    ($this->api)()->postJson("/api/v1/cats/{$full->slug}/pet")->assertJsonPath('bonding', 10)->assertJsonPath('gained', 0);
    $visitor = Cat::where('rarity', 'rare')->first();
    ($this->api)()->postJson("/api/v1/cats/{$visitor->slug}/pet")->assertStatus(422);
});

it('lists every cat in the album and reveals one only from bonding 5', function () {
    $seen = Cat::where('rarity', 'epic')->first();
    $early = Cat::where('rarity', 'rare')->first();
    $this->user->visits()->create(['cat_id' => $seen->id, 'status' => 'left', 'arrived_at' => now()]);
    $this->user->visits()->create(['cat_id' => $early->id, 'status' => 'left', 'arrived_at' => now()]);
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $seen->id, 'status' => 'visitor', 'bonding' => 5, 'visits_count' => 1]);
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => $early->id, 'status' => 'visitor', 'bonding' => 4.5, 'visits_count' => 1]);

    $res = ($this->api)()->getJson('/api/v1/album')->assertOk()
        ->assertJsonPath('total', Cat::count())->assertJsonPath('seen', 1);
    $cats = collect($res->json('cats'));
    expect($cats->first()['rarity'])->toBe('common') // ordered by rarity
        ->and($cats->firstWhere('cat', $seen->slug))->toMatchArray(['seen' => true, 'name' => $seen->name, 'visits' => 1])
        ->and($cats->firstWhere('cat', $early->slug)['seen'])->toBeFalse()
        ->and($cats->firstWhere('seen', false)['name'])->toBeNull()
        ->and($cats->firstWhere('seen', false)['favorite'])->not->toBeNull(); // hint
});

it('dresses a resident with owned items and gives them back when it leaves', function () {
    $cat = Cat::where('rarity', 'common')->first();
    ($this->bond)($cat->slug);
    app(\App\Services\Ledger::class)->credit($this->user, 'gold', 500, 'test');
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'hat_beanie'])->assertOk();
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'neck_collar'])->assertOk();
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'neck_scarf'])->assertOk();

    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'hat_beanie', 'neck' => 'neck_collar'])->assertOk()
        ->assertJsonPath('head', 'hat_beanie')->assertJsonPath('neck', 'neck_collar');
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'neck_scarf'])->assertStatus(422)->assertJsonPath('error', 'wrong_slot');
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'hat_crown'])->assertStatus(422); // not owned
    // Swapping returns the old item; the state shows what each cat wears.
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['neck' => 'neck_scarf'])->assertOk();
    ($this->api)()->getJson('/api/v1/state')->assertJsonFragment(['cat' => $cat->slug, 'head' => 'hat_beanie', 'neck' => 'neck_scarf'])
        ->assertJsonFragment(['item' => 'neck_collar', 'count' => 1]);

    ($this->api)()->postJson("/api/v1/cats/{$cat->slug}/release")->assertOk();
    $state = ($this->api)()->getJson('/api/v1/state')->assertOk();
    $inv = collect($state->json('inventory'))->pluck('count', 'item');
    expect($inv['hat_beanie'])->toBe(1)->and($inv['neck_scarf'])->toBe(1)->and($inv['neck_collar'])->toBe(1);
    // Visitors can't be dressed.
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'hat_beanie'])->assertStatus(422);
});

it('takes an item off with null and returns worn items when a cat leaves by decay', function () {
    Carbon::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now()])->save();
    $cat = Cat::where('rarity', 'common')->first();
    $pc = ($this->bond)($cat->slug, 6.0);
    app(\App\Services\Ledger::class)->credit($this->user, 'gold', 500, 'test');
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'hat_beanie'])->assertOk();
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'neck_collar'])->assertOk();

    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'hat_beanie', 'neck' => 'neck_collar'])->assertOk();
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => 'hat_beanie'])->assertOk(); // same item: no-op
    ($this->api)()->patchJson("/api/v1/cats/{$cat->slug}", ['head' => null])->assertOk()->assertJsonPath('head', null);
    $inv = collect(($this->api)()->getJson('/api/v1/state')->json('inventory'))->pluck('count', 'item');
    expect($inv['hat_beanie'])->toBe(1)->and($inv->has('neck_collar'))->toBeFalse();

    Carbon::setTestNow('2026-12-02 11:00:00'); // one missed day: common -2 -> 4, below the leave threshold
    $state = ($this->api)()->getJson('/api/v1/state')->assertOk();
    $inv = collect($state->json('inventory'))->pluck('count', 'item');
    expect($pc->fresh()->status)->toBe('left')
        ->and($pc->fresh()->neck_item_id)->toBeNull()
        ->and($inv['neck_collar'])->toBe(1);
});

it('refuses to sell clothes without enough gold', function () {
    ($this->api)()->postJson('/api/v1/shop/buy', ['item' => 'hat_crown'])->assertStatus(422);
});
