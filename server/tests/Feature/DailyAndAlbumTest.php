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

it('lists every cat in the album, unseen ones without a name', function () {
    $seen = Cat::where('rarity', 'epic')->first();
    $this->user->visits()->create(['cat_id' => $seen->id, 'status' => 'left', 'arrived_at' => now()]);

    $res = ($this->api)()->getJson('/api/v1/album')->assertOk()
        ->assertJsonPath('total', Cat::count())->assertJsonPath('seen', 1);
    $cats = collect($res->json('cats'));
    expect($cats->first()['rarity'])->toBe('common') // ordered by rarity
        ->and($cats->firstWhere('cat', $seen->slug))->toMatchArray(['seen' => true, 'name' => $seen->name, 'visits' => 1])
        ->and($cats->firstWhere('seen', false)['name'])->toBeNull()
        ->and($cats->firstWhere('seen', false)['favorite'])->not->toBeNull(); // hint
});
