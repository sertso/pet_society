<?php

namespace App\Services;

use App\Exceptions\GameRuleException;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** The only place balances change. Every change writes a ledger row. */
class Ledger
{
    public const CURRENCIES = ['gold']; // no paid currency (owner 2026-12-19)

    public function credit(User $user, string $currency, int $amount, string $reason, ?Model $source = null): LedgerEntry
    {
        $this->assertPositive($amount);

        return $this->apply($user, $currency, $amount, $reason, $source);
    }

    public function debit(User $user, string $currency, int $amount, string $reason, ?Model $source = null): LedgerEntry
    {
        $this->assertPositive($amount);

        return $this->apply($user, $currency, -$amount, $reason, $source);
    }

    private function assertPositive(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Ledger amounts must be positive; use credit or debit.');
        }
    }

    private function apply(User $user, string $currency, int $delta, string $reason, ?Model $source): LedgerEntry
    {
        if (! in_array($currency, self::CURRENCIES, true)) {
            throw new InvalidArgumentException("Unknown currency {$currency}");
        }
        if ($delta === 0) {
            throw new InvalidArgumentException('Ledger amount must not be zero.');
        }

        return DB::transaction(function () use ($user, $currency, $delta, $reason, $source) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first()
                ?? throw new InvalidArgumentException('User has no wallet.');
            $balance = $wallet->{$currency} + $delta;
            if ($balance < 0) {
                throw new GameRuleException('insufficient_funds', "Not enough {$currency}.");
            }
            $wallet->forceFill([$currency => $balance])->save();

            return LedgerEntry::create([
                'user_id' => $user->id,
                'currency' => $currency,
                'amount' => $delta,
                'balance_after' => $balance,
                'reason' => $reason,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
            ]);
        });
    }
}
