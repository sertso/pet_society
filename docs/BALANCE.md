# Balance simulation

Run: `cd server && php artisan porchlings:simulate --players=1000 --days=60 --visits-per-day=12`
(`--json` for raw numbers). Code: `server/app/Support/BalanceSimulator.php`. It reads only
`config/porchlings.php`, so a config change can be checked in seconds before players see it.

Player model: always feeds the food tier that matches the cat (buys it if needed), buys the
cheapest toy it can afford while keeping 10 gold, buys a matching bed when a cat bonds,
logs in daily (no decay). 12 visits/day is about two 5-minute sessions; 36 is a heavy player.

## Results with the current config (2026-12-19, 1,000 players, median days)

| Milestone | 12 visits/day | 36 visits/day |
|---|---|---|
| First Rare seen | 0.4 | 0.2 |
| First Epic seen | 0.9 | 0.3 |
| First Legendary seen | 2.0 (p90 6.6) | 0.7 |
| First bonded cat | 1.4 | 0.6 |
| All 15 cats bonded | 12.5 | 4.2 |
| Last toy (Scratching post) bought | 11.9 | 4.0 |

Economy at 36 visits/day over the run: earned ~2,970 gold, food ~1,840, toys 660, beds ~260.
Gold never piles up while food matches the cat, because Rare+ food eats most of the drop.

## Findings

1. **Content runs out fast.** A matched meal gives +1 bonding, so each cat bonds in about
   10 visits, and the 15 MVP cats are all bonded in ~150 visits (12 days casual, 4 days heavy).
   Bonded cats leave the visitor pool, which speeds up the rest.
2. **Kibble economy:** a Common cat drops 1-3 gold and kibble costs 1, so commons are a small
   but steady earner; the real gold sinks are toys and beds. No inflation in the first weeks.
3. **First Legendary in ~2 days** for a casual player. Owner asked to raise Legendary, so this
   looks intended, but it also means the rarest cat is not a long-term goal.

## Levers (owner decision; not changed)

- Halve every positive bonding gain (matched food +0.5): first bond 3.5 days, all 15 in ~24 days
  at 12 visits/day.
- Bond threshold by rarity (e.g. Common 10, Legendary 20) keeps commons quick and rares special.
- More cats per release (seasonal cats) extends content without slowing anyone down.
- Longer `visits.interval_seconds` lowers visits per session.
