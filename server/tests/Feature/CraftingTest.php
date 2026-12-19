<?php

use App\Models\MinigameSession;
use App\Models\User;
use App\Support\Minigames\Yarn;
use App\Support\SecureRandom;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);
    $this->solve = function (string $session) {
        Carbon::setTestNow(now()->addSeconds(10));

        return MinigameSession::find($session)->puzzle['solution'];
    };
});

afterEach(fn () => Carbon::setTestNow());

it('builds yarn puzzles that start tangled and have a tangle-free layout', function () {
    $yarn = new Yarn(new SecureRandom);
    foreach (range(1, 30) as $_) {
        $p = $yarn->generate(5);
        expect($yarn->solved($p['solution'], $p['edges'], 0.03, 0.012))->toBeTrue();
        expect($p['nodes'])->toHaveCount(10)->and($p['edges'])->toHaveCount(15)
            ->and($yarn->crossings($p['nodes'], $p['edges']))->toBeGreaterThan(0)
            ->and($yarn->solved($p['solution'], $p['edges'], 0, 0))->toBeTrue();
    }
});

it('gives a token for a solved yarn and crafts the item after enough wins', function () {
    config(['porchlings.blueprints.items.neck_collar' => 2]);
    ($this->api)()->postJson('/api/v1/minigames/start')->assertStatus(422)->assertJsonPath('error', 'no_blueprint');
    ($this->api)()->postJson('/api/v1/blueprints/bed_legendary/start')->assertStatus(422); // bought only
    ($this->api)()->postJson('/api/v1/blueprints/neck_collar/start')->assertOk()->assertJsonPath('active', 'neck_collar');

    $game = ($this->api)()->postJson('/api/v1/minigames/start')->assertOk()->json();
    expect($game)->not->toHaveKey('solution')->and($game['nodes'])->toHaveCount(10);
    // The scrambled start is no win, and a finished game can't be sent again.
    Carbon::setTestNow(now()->addSeconds(10));
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $game['nodes']])
        ->assertOk()->assertJsonPath('won', false);
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $game['nodes']])
        ->assertStatus(422)->assertJsonPath('error', 'no_session');

    foreach ([1 => null, 2 => 'neck_collar'] as $win => $crafted) {
        Carbon::setTestNow();
        $game = ($this->api)()->postJson('/api/v1/minigames/start')->assertOk()->json();
        $solution = ($this->solve)($game['session']);
        ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $solution])
            ->assertOk()->assertJsonPath('won', true)->assertJsonPath('crafted', $crafted)
            ->assertJsonPath('tokens', $win === 2 ? 0 : 1)->assertJsonPath('blueprints.wins_today', $win);
    }
    $inv = collect(($this->api)()->getJson('/api/v1/state')->json('inventory'))->pluck('count', 'item');
    expect($inv['neck_collar'])->toBe(1);
});

it('rejects too-fast wins, bad layouts and other players\' games, and caps wins per day', function () {
    config(['porchlings.blueprints.daily_wins' => 1]);
    ($this->api)()->postJson('/api/v1/blueprints/hat_bow/start')->assertOk();
    $game = ($this->api)()->postJson('/api/v1/minigames/start')->json();
    $solution = MinigameSession::find($game['session'])->puzzle['solution'];
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $solution])
        ->assertJsonPath('won', false); // under min_seconds

    $game = ($this->api)()->postJson('/api/v1/minigames/start')->json();
    $solution = ($this->solve)($game['session']);
    $other = $this->postJson('/api/v1/auth/guest')->json('token');
    app('auth')->forgetGuards();
    $this->withToken($other)->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $solution])
        ->assertStatus(422)->assertJsonPath('error', 'no_session');
    app('auth')->forgetGuards();
    $bad = $solution;
    $bad[0] = [2, 0.5]; // outside the board
    ($this->withToken($this->token))->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $bad])
        ->assertJsonPath('won', false);
    $game = ($this->api)()->postJson('/api/v1/minigames/start')->json();
    $solution = ($this->solve)($game['session']);
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => array_slice($solution, 1)])
        ->assertJsonPath('won', false); // a ball missing

    $game = ($this->api)()->postJson('/api/v1/minigames/start')->json();
    $solution = ($this->solve)($game['session']);
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $solution])->assertJsonPath('won', true);
    // After the cap: still playable, no token.
    $game = ($this->api)()->postJson('/api/v1/minigames/start')->assertOk()->assertJsonPath('practice', true)->json();
    $solution = ($this->solve)($game['session']);
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $game['session'], 'positions' => $solution])
        ->assertJsonPath('won', true)->assertJsonPath('practice', true)->assertJsonPath('blueprints.items.5.tokens', 1)
        ->assertJsonPath('blueprints.wins_today', 1);
});

it('checks the daily cap again at the finish and keeps one open game at a time', function () {
    config(['porchlings.blueprints.daily_wins' => 1]);
    ($this->api)()->postJson('/api/v1/blueprints/hat_bow/start')->assertOk();
    $a = ($this->api)()->postJson('/api/v1/minigames/start')->json('session');
    $b = ($this->api)()->postJson('/api/v1/minigames/start')->json('session');
    Carbon::setTestNow(now()->addSeconds(10));
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $a, 'positions' => MinigameSession::find($a)->puzzle['solution']])
        ->assertStatus(422)->assertJsonPath('error', 'no_session'); // replaced by the newer game
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $b, 'positions' => MinigameSession::find($b)->puzzle['solution']])
        ->assertJsonPath('won', true);

    // Two games started before any win: only the first win under the cap counts.
    config(['porchlings.blueprints.daily_wins' => 2]);
    Carbon::setTestNow();
    $c = ($this->api)()->postJson('/api/v1/minigames/start')->json('session');
    Carbon::setTestNow(now()->addSeconds(10));
    config(['porchlings.blueprints.daily_wins' => 1]);
    ($this->api)()->postJson('/api/v1/minigames/result', ['session' => $c, 'positions' => MinigameSession::find($c)->puzzle['solution']])
        ->assertOk()->assertJsonPath('won', true)->assertJsonPath('practice', true); // no token after the cap
});
