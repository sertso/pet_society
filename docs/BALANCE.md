# Balance simulation

Run: `cd server && php artisan porchlings:simulate --players=1000 --days=60 --visits-per-day=12`
(`--json` for raw numbers). Code: `server/app/Support/BalanceSimulator.php`. It reads only
`config/porchlings.php`, so a config change can be checked in seconds before players see it.

Player model: feeds the food tier that matches the cat (buys it if needed; falls back to a
cheaper food when it cannot afford it), buys the cheapest toy and a matching bed for each bonded
cat while keeping a 10-gold food reserve (`--reserve`), logs in daily (no decay).
12 visits/day is about two 5-minute sessions; 36 is a heavy player. Medians are over players
who reached the milestone; the `reached` column says how many did (100% unless noted).
Override any config value with `--set`, e.g. `--set=bonding.first_bond_multiplier=1`.

## Results with the current config (2026-12-19, 1,000 players, median days)

| Milestone | 12 visits/day | 36 visits/day |
|---|---|---|
| First Rare seen | 0.4 | 0.2 |
| First Epic seen | 0.8 | 0.3 |
| First Legendary seen | 2.0 (p90 6.6) | 0.7 |
| First bonded cat | 2.2 (was 1.7 with bonding_k 0.5) | 0.6 |
| All 15 cats bonded | 12.4 | 4.1 |
| Last toy (Scratching post) bought | 11.9 (90% reach it before content ends) | 4.0 (90%) |

Economy until all cats are bonded (12 visits/day): earned ~2,940 gold, food ~1,835, toys 660,
beds ~260. Gold on day 7: median 87. No player ran out of both gold and food. After all cats
are bonded there are no visits, so nothing earns or spends: the post-content economy is not modelled.

## Findings

1. **Content runs out fast.** A matched meal gives +1 bonding, so each cat bonds in about
   10 visits (the first cat in 4, with the x3 first-bond bonus), and the 15 MVP cats are all bonded in ~150 visits (12 days casual, 4 days heavy).
   Bonded cats leave the visitor pool, which speeds up the rest.
2. **Kibble economy:** a Common cat drops 1-3 gold and kibble costs 1, so commons are a small
   but steady earner; the real gold sinks are toys and beds. No inflation in the first weeks.
3. **First Legendary in ~2 days** for a casual player. Owner asked to raise Legendary, so this
   looks intended, but it also means the rarest cat is not a long-term goal.

## Cat pick inside a rarity (2026-12-19)

`cat_pick.bonding_k` lowered 0.5 -> 0.2 after the owner's first phone test: the first fed common
(Biscuit) kept coming back because its bonding raised its weight (`1 + k * bonding`). With 0.2 a
cat at bonding 6 is 2.2x as likely as a new one instead of 4x. Cost: first bond 1.7 -> 2.2 days
casual; all 15 still ~12.4 days.

## Gold by food tier (2026-12-19)

Owner found that kibble for a Legendary paid like a golden fish. Gold left is now the rarity's range
times `gold_by_tier_diff` (matched 1.0, one tier below 0.6, then 0.4, 0.3, 0.2; never below 1).
A Legendary fed kibble leaves 16-24 gold, still more than a Common. Sim (12 visits/day): gold on
day 7 median 65 (was 87); nobody runs out of food and gold.

## Bed spots and yard expansion (2026-12-19)

A cat moves in only with a free bed (1 bed = 1 cat, owner 2026-12-19). One Cozy box is free;
more beds are bought (20 to 2000 gold). Room: 4 beds in the base yard, +4 with the right-side
expansion (600 gold). A cat that reaches 10 with no free bed loses 1 bonding at collect. The left side (400 gold) adds a second bowl (two visitors at once).
The simulator does not model either yet, so "all 15 bonded" above assumes unlimited room.

## Food packs (2026-12-19)

Owner: kibble 5 for 5 gold meant feeding a common cat (1-3 gold) barely broke even. Food is now
sold in packs of 10 (`food_pack`) for the old price of 5, so every food costs half per feed:
kibble 0.5, tuna 2, drumstick 5, salmon 14, golden fish 35. Sim (500 players, 12 visits/day):
gold on day 7 median 88, nobody runs out of gold and food.

## Levers (owner decision 2026-12-19: keep the current pace; revisit only with tester data)

- Halve every positive bonding gain (matched food +0.5): first bond 3.7 days, all 15 in ~24 days
  at 12 visits/day (`--set=bonding.by_tier_diff.0=0.5 --set=bonding.by_tier_diff.1=1
  --set=bonding.by_tier_diff.2=1.5 --set=bonding.by_tier_diff.3=1.5 --set=bonding.by_tier_diff.4=1.5`).
- Bond threshold by rarity (e.g. Common 10, Legendary 20) keeps commons quick and rares special.
- More cats per release (seasonal cats) extends content without slowing anyone down.
- Longer `visits.interval_seconds` lowers visits per session.
