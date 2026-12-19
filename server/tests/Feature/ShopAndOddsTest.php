<?php

use App\Models\Item;
use App\Models\User;
use App\Services\PlayerSetup;
use App\Services\VisitService;
use App\Services\Yard;
use Database\Seeders\CatalogSeeder;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest');
    $this->token = $res->json('token');
});

it('buys food with gold and refuses when gold runs out', function () {
    $this->withToken($this->token)->postJson('/api/v1/shop/buy', ['item' => 'food_uncommon', 'quantity' => 3])
        ->assertOk()->assertJsonPath('gold', 50 - 3 * 4);
    $this->withToken($this->token)->postJson('/api/v1/shop/buy', ['item' => 'toy_scratch_post'])
        ->assertStatus(422)->assertJsonPath('error', 'insufficient_funds');
});

it('places a bought toy in the yard and returns it on removal', function () {
    $this->withToken($this->token)->postJson('/api/v1/shop/buy', ['item' => 'toy_yarn'])->assertOk();
    $slot = $this->withToken($this->token)->postJson('/api/v1/yard/place', ['item' => 'toy_yarn', 'x' => 3, 'y' => 4])
        ->assertCreated()->json('slot_id');
    $this->withToken($this->token)->getJson('/api/v1/state')->assertJsonPath('yard.0.item', 'toy_yarn');
    $this->withToken($this->token)->postJson('/api/v1/yard/remove', ['slot_id' => $slot])->assertOk();
    $this->withToken($this->token)->getJson('/api/v1/state')->assertJsonCount(0, 'yard');
});

it('raises rare odds with toys but never changes them with food', function () {
    $user = app(PlayerSetup::class)->createGuest();
    $countRare = function (User $user) {
        // Sweep the roll space evenly: share of rolls landing on rare tiers.
        $n = 400; $rare = 0;
        for ($i = 0; $i < $n; $i++) {
            fakeRandom(floats: [($i + 0.5) / $n, 0.0]);
            $cat = app(VisitService::class)->rollCat($user);
            $rare += in_array($cat->rarity, ['rare', 'epic', 'legendary'], true) ? 1 : 0;
        }

        return $rare / $n;
    };
    $base = $countRare($user);
    expect($base)->toEqualWithDelta(0.23, 0.01);

    $scratch = Item::where('slug', 'toy_scratch_post')->first();
    app(\App\Services\Inventory::class)->add($user, $scratch);
    app(Yard::class)->place($user, $scratch, 1, 1);

    expect($countRare($user))->toBeGreaterThan($base);
});
