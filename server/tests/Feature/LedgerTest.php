<?php

use App\Exceptions\GameRuleException;
use App\Models\LedgerEntry;
use App\Services\Ledger;
use App\Services\PlayerSetup;
use Database\Seeders\CatalogSeeder;

beforeEach(fn () => $this->seed(CatalogSeeder::class));

it('gives a new guest the starting gold through the ledger', function () {
    $user = app(PlayerSetup::class)->createGuest();

    expect($user->wallet->gold)->toBe(config('porchlings.wallet.starting_gold'))
        ->and((int) LedgerEntry::where('user_id', $user->id)->where('reason', 'starter')->sum('amount'))
        ->toBe(config('porchlings.wallet.starting_gold'));
});

it('records every change with the balance after it', function () {
    $user = app(PlayerSetup::class)->createGuest();
    $ledger = app(Ledger::class);

    $ledger->credit($user, 'gold', 10, 'visit');
    $entry = $ledger->debit($user, 'gold', 15, 'shop');

    expect($entry->amount)->toBe(-15)
        ->and($entry->balance_after)->toBe(config('porchlings.wallet.starting_gold') - 5)
        ->and($user->wallet->fresh()->gold)->toBe($entry->balance_after);
});

it('refuses to go below zero and changes nothing', function () {
    $user = app(PlayerSetup::class)->createGuest();

    expect(fn () => app(Ledger::class)->debit($user, 'gold', 10_000, 'shop'))
        ->toThrow(GameRuleException::class);
    expect($user->wallet->fresh()->gold)->toBe(config('porchlings.wallet.starting_gold'))
        ->and(LedgerEntry::where('user_id', $user->id)->count())->toBe(1);
});
