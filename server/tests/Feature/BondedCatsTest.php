<?php

use App\Models\Cat;
use App\Models\Item;
use App\Models\PlayerCat;
use App\Models\User;
use App\Services\Decay;
use App\Services\Inventory;
use App\Support\NameFilter;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\Date;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    config(['porchlings.starter_items' => ['food_common' => 5]]); // no starter bed: these tests manage beds
    $res = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->token = $res->json('token');
    $this->user = User::find($res->json('user_id'));
    $this->api = fn () => $this->withToken($this->token);
    $this->bond = function (string $slug, float $bonding = 10.0): PlayerCat {
        return PlayerCat::create([
            'user_id' => $this->user->id, 'cat_id' => Cat::where('slug', $slug)->value('id'),
            'bonding' => $bonding, 'status' => 'bonded', 'visits_count' => 10,
        ]);
    };
});

it('decays bonded cats per missed day by rarity and lets weak cats leave', function () {
    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now()])->save();
    $common = ($this->bond)('ginger_tabby', 8.0);   // -2/day
    $legend = ($this->bond)('moon_cat', 10.0);      // -0.5/day

    Date::setTestNow('2026-12-03 11:00:00'); // two full days missed
    ($this->api)()->getJson('/api/v1/state')->assertOk()
        ->assertJsonPath('decay.periods', 2)
        ->assertJsonPath('decay.left', ['ginger_tabby']);

    expect($common->fresh()->status)->toBe('left')
        ->and($common->fresh()->bonding)->toBe(4.0)
        ->and($legend->fresh()->bonding)->toBe(9.0);

    // Opening again the same day does not decay twice.
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.periods', 0);
    expect($legend->fresh()->bonding)->toBe(9.0);

    // The next whole day after the last counted one decays again.
    Date::setTestNow('2026-12-04 10:30:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.periods', 1);
    expect($legend->fresh()->bonding)->toBe(8.5);
    Date::setTestNow();
});

it('does not decay within a day of feeding and never decays visitors', function () {
    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now()])->save();
    $bonded = ($this->bond)('siamese', 9.0);
    $visitor = PlayerCat::create(['user_id' => $this->user->id, 'cat_id' => Cat::where('slug', 'calico')->value('id'), 'bonding' => 3, 'status' => 'visitor', 'visits_count' => 1]);

    Date::setTestNow('2026-12-02 09:59:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.periods', 0);
    Date::setTestNow('2026-12-05 10:00:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.periods', 4);

    expect($bonded->fresh()->bonding)->toBe(5.0)
        ->and($bonded->fresh()->status)->toBe('bonded')
        ->and($visitor->fresh()->bonding)->toBe(3.0);
    Date::setTestNow();
});

it('spends cat-sitter tokens before decaying and returns the bed of a cat that leaves', function () {
    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now(), 'sitter_tokens' => 1])->save();
    $bed = Item::where('slug', 'bed_common')->first();
    $pc = ($this->bond)('tuxedo', 6.0);
    $pc->forceFill(['bed_item_id' => $bed->id])->save();

    Date::setTestNow('2026-12-02 10:00:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.sitter_used', 1);
    expect($pc->fresh()->bonding)->toBe(6.0)->and($this->user->fresh()->sitter_tokens)->toBe(0);

    Date::setTestNow('2026-12-03 10:00:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.left', ['tuxedo']);
    expect($pc->fresh()->bed_item_id)->toBeNull()
        ->and($this->user->inventory()->where('item_id', $bed->id)->value('count'))->toBe(1);
    Date::setTestNow();
});

it('applies the wrong-bed penalty and warns about the next cat to leave', function () {
    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now()])->save();
    $pc = ($this->bond)('siamese', 7.0); // rare: -1/day, common bed: -1 more
    $pc->forceFill(['bed_item_id' => Item::where('slug', 'bed_common')->value('id')])->save();
    ($this->bond)('moon_cat', 10.0);

    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('leave_warning', null);
    Date::setTestNow('2026-12-02 10:00:00');
    ($this->api)()->getJson('/api/v1/state')
        ->assertJsonPath('leave_warning.cat', 'siamese'); // 5.0 now, 3.0 after one more miss
    expect($pc->fresh()->bonding)->toBe(5.0);
    Date::setTestNow();
});

it('earns a sitter token every 7 feeding days, max 2', function () {
    $decay = app(Decay::class);
    for ($d = 1; $d <= 21; $d++) {
        $decay->recordFeeding($this->user, Date::parse("2026-12-{$d} 12:00:00"));
        $decay->recordFeeding($this->user, Date::parse("2026-12-{$d} 18:00:00")); // same day: no count
    }
    expect($this->user->fresh()->feeding_days)->toBe(21)
        ->and($this->user->fresh()->sitter_tokens)->toBe(2);
});

it('names a bonded cat and gives it a bed from the inventory', function () {
    ($this->bond)('calico');
    app(Inventory::class)->add($this->user, Item::where('slug', 'bed_uncommon')->first());
    app(Inventory::class)->add($this->user, Item::where('slug', 'bed_common')->first());

    ($this->api)()->patchJson('/api/v1/cats/calico', ['name' => '  Mrs   Patches ', 'bed' => 'bed_uncommon'])
        ->assertOk()->assertJsonPath('name', 'Mrs Patches')->assertJsonPath('bed', 'bed_uncommon');
    ($this->api)()->patchJson('/api/v1/cats/calico', ['bed' => 'bed_common'])->assertOk();

    $inv = fn (string $slug) => $this->user->inventory()->where('item_id', Item::where('slug', $slug)->value('id'))->value('count');
    expect($inv('bed_uncommon'))->toBe(1)->and($inv('bed_common'))->toBe(0);
});

it('refuses bad names, beds the player lacks and cats that are not bonded', function () {
    ($this->bond)('calico');
    ($this->api)()->patchJson('/api/v1/cats/calico', ['name' => 'Sh1t head'])->assertStatus(422)->assertJsonPath('error', 'name_not_allowed');
    ($this->api)()->patchJson('/api/v1/cats/calico', ['name' => 'http://x.y'])->assertStatus(422);
    ($this->api)()->patchJson('/api/v1/cats/calico', ['bed' => 'bed_epic'])->assertStatus(422);
    ($this->api)()->patchJson('/api/v1/cats/calico', ['bed' => 'food_common'])->assertStatus(422)->assertJsonPath('error', 'not_a_bed');
    ($this->api)()->patchJson('/api/v1/cats/siamese', ['name' => 'Mochi'])->assertStatus(422)->assertJsonPath('error', 'cat_not_bonded');
    // A failed bed change does not keep the name change from the same request.
    ($this->api)()->patchJson('/api/v1/cats/calico', ['name' => 'Patch', 'bed' => 'bed_epic'])->assertStatus(422);
    expect(PlayerCat::where('user_id', $this->user->id)->first()->name)->toBeNull();
});

it('filters names without blocking normal cat names', function () {
    $f = new NameFilter;
    foreach (['Cassie', 'Jasper', 'Sussex', 'Grape', 'Mr. Whiskers'] as $ok) {
        expect($f->clean(str_replace('.', '', $ok)))->not->toBeNull();
    }
    foreach (['F U C K', 'sh!t', 'fuckface', 'ass', '', str_repeat('a', 17), '<b>x</b>'] as $bad) {
        expect($f->clean($bad))->toBeNull();
    }
});

it('blocks lookalike, accented and stretched spellings', function () {
    $f = new NameFilter;
    foreach (['fuсk' /* Cyrillic с */, 'ｆｕｃｋ', 'fuuuck', 'fück', 'shiiit', 'sexy', 'boobs'] as $bad) {
        expect($f->clean($bad))->toBeNull();
    }
    foreach (['Bob', 'Zoë', 'Mittens', 'Bella'] as $ok) {
        expect($f->clean($ok))->not->toBeNull();
    }
});

it('charges missed days before a feed moves the clock', function () {
    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now()])->save();
    $pc = ($this->bond)('moon_cat', 10.0);
    fakeRandom(floats: [0.0, 0.0], ints: [2]);
    Date::setTestNow('2026-12-04 10:00:00'); // 3 missed days, no /state call before feeding
    $visit = ($this->api)()->postJson('/api/v1/yard/tick')->assertOk()->json('visit');
    ($this->api)()->postJson('/api/v1/yard/feed', ['visit_id' => $visit['id'], 'food' => 'food_common'])->assertOk();
    expect($pc->fresh()->bonding)->toBe(8.5);
    Date::setTestNow();
});

it('counts feeding days on a rolling 24 hours and keeps tokens with no bonded cats', function () {
    $decay = app(Decay::class);
    $decay->recordFeeding($this->user, Date::parse('2026-12-01 23:00:00'));
    $decay->recordFeeding($this->user, Date::parse('2026-12-02 01:00:00')); // new calendar day, same 24 h
    expect($this->user->fresh()->feeding_days)->toBe(1);

    Date::setTestNow('2026-12-01 10:00:00');
    $this->user->forceFill(['last_fed_at' => now(), 'sitter_tokens' => 2])->save();
    Date::setTestNow('2026-12-03 10:00:00');
    ($this->api)()->getJson('/api/v1/state')->assertJsonPath('decay.sitter_used', 0);
    expect($this->user->fresh()->sitter_tokens)->toBe(2);
    Date::setTestNow();
});
