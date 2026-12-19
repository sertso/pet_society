<?php

use App\Models\AdReward;
use App\Models\Cat;
use App\Models\LedgerEntry;
use App\Models\PlayerCat;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['porchlings.ads.enabled' => true, 'porchlings.ads.fake' => false,
        'porchlings.ads.ad_units' => ['ca-app-pub-1111111111111111/1234567890']]);
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);

    // A test signing key standing in for Google's published AdMob verifier keys.
    $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $pem = openssl_pkey_get_details($this->key)['key'];
    Cache::forget('admob_ssv_keys');
    Http::fake(['www.gstatic.com/*' => Http::response(['keys' => [['keyId' => 1234, 'pem' => $pem, 'base64' => 'x']]])]);

    // Builds a signed SSV callback URL the way AdMob does.
    $this->callback = function (array $params, $key = null) {
        $query = http_build_query($params + [
            'ad_network' => '5450213213286189855', 'ad_unit' => '1234567890', 'reward_amount' => '1',
            'reward_item' => 'Reward', 'timestamp' => (string) (time() * 1000),
        ]);
        openssl_sign($query, $sig, $key ?? $this->key, OPENSSL_ALGO_SHA256);
        $b64 = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');

        return "/api/v1/ads/callback?{$query}&signature={$b64}&key_id=1234";
    };
    $this->watch = function (string $placement, ?string $tx = null) {
        $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => $placement])->assertOk();
        $this->get(($this->callback)(['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'),
            'transaction_id' => $tx ?? bin2hex(random_bytes(8))]))->assertOk();

        return ($this->api)()->getJson('/api/v1/ads/'.$start->json('id'))->assertOk();
    };
});

afterEach(fn () => Carbon::setTestNow());

it('is off by default and shows no offers', function () {
    config(['porchlings.ads.enabled' => false]);
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads', null)->assertJsonMissingPath('wallet.paid');
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertStatus(422)->assertJsonPath('error', 'ads_off');
});

it('grants gold only after a signed SSV callback, through the ledger', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    ($this->api)()->getJson('/api/v1/ads/'.$start->json('id'))->assertJsonPath('status', 'pending')->assertJsonPath('gold', 50);

    $url = ($this->callback)(['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'), 'transaction_id' => 'tx1']);
    $this->get($url)->assertOk();
    $this->get($url)->assertOk(); // AdMob retries: still counted once

    ($this->api)()->getJson('/api/v1/ads/'.$start->json('id'))
        ->assertJsonPath('status', 'granted')->assertJsonPath('reward.gold', 30)->assertJsonPath('gold', 80)
        ->assertJsonPath('ads.gold.left', 4);
    expect(LedgerEntry::where('user_id', $this->user->id)->where('reason', 'ad')->sum('amount'))->toEqual(30);
});

it('rejects forged or tampered callbacks', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    $params = ['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'), 'transaction_id' => 'tx2'];

    $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $this->get(($this->callback)($params, $other))->assertStatus(400);
    $this->get(str_replace('reward_amount=1', 'reward_amount=9', ($this->callback)($params)))->assertStatus(400);
    $this->get('/api/v1/ads/callback?custom_data='.$start->json('id'))->assertStatus(400);
    // Signed, but for someone else's view: ignored.
    $this->get(($this->callback)(['user_id' => '999999'] + $params))->assertOk();

    expect(AdReward::find($start->json('id'))->status)->toBe('pending');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('wallet.gold', 50);
});

it('stops at the daily cap and resets the next UTC day', function () {
    foreach (range(1, 5) as $i) {
        ($this->watch)('gold')->assertJsonPath('status', 'granted');
    }
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads.gold.left', 0)->assertJsonPath('wallet.gold', 50 + 150);
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertStatus(422)->assertJsonPath('error', 'ad_cap');

    Carbon::setTestNow(now('UTC')->addDay()->startOfDay()->addMinute());
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads.gold.left', 5);
});

it('doubles the gold of today\'s morning gift once', function () {
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads.gift_double.left', 0);
    PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => Cat::where('rarity', 'rare')->value('id'),
        'status' => 'bonded', 'bonding' => 10, 'visits_count' => 10]);
    fakeRandom(floats: [0.9], ints: [8]);
    ($this->api)()->postJson('/api/v1/gifts/claim')->assertOk();
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads.gift_double.left', 1)->assertJsonPath('ads.gift_double.gold', 8);

    ($this->watch)('gift_double')->assertJsonPath('reward.gold', 8)->assertJsonPath('gold', 50 + 8 + 8)
        ->assertJsonPath('ads.gift_double.left', 0);
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gift_double'])->assertStatus(422);

    // The next day's gift can be doubled again.
    Carbon::setTestNow(now()->addHours(21));
    fakeRandom(floats: [0.9], ints: [6]);
    ($this->api)()->postJson('/api/v1/gifts/claim')->assertOk();
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('ads.gift_double.gold', 6)->assertJsonPath('ads.gift_double.left', 1);
});

it('gives a blueprint token that can finish the item', function () {
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'token'])->assertStatus(422)->assertJsonPath('error', 'no_blueprint');
    ($this->api)()->postJson('/api/v1/blueprints/bed_common/start')->assertOk();

    ($this->watch)('token')->assertJsonPath('reward.tokens', 1)->assertJsonPath('ads.token.left', 2);
    ($this->watch)('token')->assertJsonPath('reward.tokens', 2);
    ($this->watch)('token')->assertJsonPath('reward.crafted', 'bed_common')->assertJsonPath('reward.tokens', 0);
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'token'])->assertStatus(422)->assertJsonPath('error', 'ad_cap');
});

it('refuses a view verified too late or when the cap was reached meanwhile', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    Carbon::setTestNow(now()->addMinutes(31));
    $this->get(($this->callback)(['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'), 'transaction_id' => 'late']))->assertOk();
    ($this->api)()->getJson('/api/v1/ads/'.$start->json('id'))->assertJsonPath('status', 'refused')->assertJsonPath('gold', 50);
});

it('lets test servers grant without SSV only when ADS_FAKE is on', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk()->assertJsonPath('fake', false);
    ($this->api)()->postJson('/api/v1/ads/'.$start->json('id').'/complete')->assertNotFound();

    config(['porchlings.ads.fake' => true]);
    ($this->api)()->postJson('/api/v1/ads/'.$start->json('id').'/complete')->assertOk()->assertJsonPath('status', 'granted')->assertJsonPath('gold', 80);
});

it('keeps views private to their player', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    $other = $this->postJson('/api/v1/auth/guest')->json('token');
    app('auth')->forgetGuards(); // the test app keeps the first player signed in otherwise
    $this->withToken($other)->getJson('/api/v1/ads/'.$start->json('id'))->assertNotFound();
});

it('ignores validly signed callbacks for ad units that are not ours', function () {
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    $params = ['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'), 'transaction_id' => 'foreign'];
    $this->get(($this->callback)(['ad_unit' => '9999999999'] + $params))->assertOk();
    config(['porchlings.ads.ad_units' => []]); // not configured: nothing counts
    $this->get(($this->callback)($params))->assertOk();
    expect(AdReward::find($start->json('id'))->status)->toBe('pending');

    config(['porchlings.ads.ad_units' => ['ca-app-pub-1111111111111111/1234567890']]);
    $this->get(($this->callback)($params))->assertOk();
    expect(AdReward::find($start->json('id'))->status)->toBe('granted');
});

it('counts one AdMob transaction once even across views', function () {
    ($this->watch)('gold', 'same-tx')->assertJsonPath('status', 'granted');
    ($this->watch)('gold', 'same-tx')->assertJsonPath('status', 'pending');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('wallet.gold', 80);
});

it('keeps an earlier view valid when the player starts another one', function () {
    $first = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->json('id');
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk();
    $this->get(($this->callback)(['custom_data' => $first, 'user_id' => (string) $this->user->id, 'transaction_id' => 'late-first']))->assertOk();
    expect(AdReward::find($first)->status)->toBe('granted');
});

it('never grants fake views in production', function () {
    config(['porchlings.ads.fake' => true]);
    app()->detectEnvironment(fn () => 'production');
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'gold'])->assertOk()->assertJsonPath('fake', false);
    ($this->api)()->postJson('/api/v1/ads/'.$start->json('id').'/complete')->assertNotFound();
    app()->detectEnvironment(fn () => 'testing');
});

it('offers x2 on a rare cat\'s coin right after collecting, not on a common\'s', function () {
    $fed = fn (string $rarity, int $gold) => \App\Models\Visit::create([
        'user_id' => $this->user->id, 'cat_id' => Cat::where('rarity', $rarity)->value('id'),
        'status' => 'fed', 'gold_left' => $gold, 'arrived_at' => now(),
    ]);
    $common = $fed('common', 3);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $common->id])->assertOk()->assertJsonPath('double', null);
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $common->id])
        ->assertStatus(422)->assertJsonPath('error', 'not_doubleable');

    $rare = $fed('rare', 12);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $rare->id])->assertOk()
        ->assertJsonPath('double.visit_id', $rare->id)->assertJsonPath('double.gold', 12)->assertJsonPath('double.left', 5);
    $start = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $rare->id])->assertOk();
    $this->get(($this->callback)(['custom_data' => $start->json('id'), 'user_id' => $start->json('user_id'), 'transaction_id' => 'coin1']))->assertOk();
    ($this->api)()->getJson('/api/v1/ads/'.$start->json('id'))->assertJsonPath('reward.gold', 12)
        ->assertJsonPath('gold', 50 + 3 + 12 + 12)->assertJsonPath('ads.visit_double.left', 4);
    // Once per coin.
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $rare->id])->assertStatus(422);

    // Too late: the offer lasts a few minutes after the collect.
    $epic = $fed('epic', 20);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $epic->id])->assertOk()->assertJsonPath('double.gold', 20);
    Carbon::setTestNow(now()->addMinutes(6));
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $epic->id])->assertStatus(422);
});

it('never doubles someone else\'s coin', function () {
    $other = User::factory()->create();
    $visit = \App\Models\Visit::create(['user_id' => $other->id, 'cat_id' => Cat::where('rarity', 'rare')->value('id'),
        'status' => 'collected', 'gold_left' => 12, 'arrived_at' => now(), 'ended_at' => now()]);
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $visit->id])->assertStatus(422);
});

it('doubles a coin once even with two videos started for it, and honours a tap just in time', function () {
    $visit = \App\Models\Visit::create(['user_id' => $this->user->id, 'cat_id' => Cat::where('rarity', 'legendary')->value('id'),
        'status' => 'fed', 'gold_left' => 20, 'arrived_at' => now()]);
    ($this->api)()->postJson('/api/v1/yard/collect', ['visit_id' => $visit->id])->assertOk();
    ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double'])->assertStatus(422); // visit_id required
    Carbon::setTestNow(now()->addMinutes(4)->addSeconds(50));
    $a = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $visit->id])->json('id');
    $b = ($this->api)()->postJson('/api/v1/ads/start', ['placement' => 'visit_double', 'visit_id' => $visit->id])->json('id');
    Carbon::setTestNow(now()->addSeconds(40)); // the video ends after the 5-minute window
    foreach ([$a => 'tx-a', $b => 'tx-b'] as $id => $tx) {
        $this->get(($this->callback)(['custom_data' => $id, 'user_id' => (string) $this->user->id, 'transaction_id' => $tx]))->assertOk();
    }
    expect(AdReward::find($a)->status)->toBe('granted')->and(AdReward::find($b)->status)->toBe('refused');
    expect((int) LedgerEntry::where('user_id', $this->user->id)->where('reason', 'ad')->sum('amount'))->toBe(20);
});
