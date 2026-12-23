# Porchlings: game design and technical spec

English working copy of the owner-approved concept (Georgian doc: https://claude.ai/artifact/2VhBGoo8xqocpoBxPXa5cj).
Numbers marked *(tunable)* are starting balance; change them in config after simulation, not in code.

## Core loop
1. A cat walks into the yard (only while the game is open; closed game = no visits).
2. The player picks which food to give it; the cat eats.
3. The cat leaves gold; the player taps it to collect.
4. Gold buys food, toys, beds, decor, clothes and yard expansion.
5. Toys make rarer cats more likely; the right food raises bonding.
6. At bonding 10 a cat stays: name, bed, clothes.

## Rarities
| Rarity | Base chance *(tunable)* | Gold per visit *(tunable)* |
|---|---|---|
| Common | 50% | 1-3 |
| Uncommon | 27% | 4-8 |
| Rare | 13% | 10-20 |
| Epic | 7% | 30-50 |
| Legendary | 3% | 80-120 |

Food does **not** affect which rarity arrives (food is chosen after arrival).

```
rarity weight  w_r = base_r * (1 + toy_r)          # toy bonus stronger for rarer tiers
cat weight     w_c = (1 + k * bonding_c) * (1 + fav_c)   # within the chosen rarity; k = 0.5 (tunable)
```
`fav_c` applies when the cat's favorite toy is in the yard. The album hints at favorites ("seen near the yarn tower").

## Bonding (0-10 per player x cat)
Satisfaction on each visit depends on food tier minus cat tier (tiers 1-5):

| Food tier vs cat tier | Bonding change *(tunable)* |
|---|---|
| 2+ higher | +3 |
| 1 higher | +2 |
| equal | +1 |
| 1-2 lower | 0 |
| 3+ lower | -1 |

- Example (Legendary): Common food -1, Rare/Epic food 0, Legendary food +1.
- Petting: tap a cat to see a stretch/purr/hearts animation. Once per visit it adds a tiny satisfaction bonus *(tunable)*; spamming gives nothing.
- **Fast first bond:** a new player's first cat bonds at 3x speed. One Rare is scripted in sessions 1-2 and one Epic around day 3.
- At 10 the status becomes `bonded`: the cat stays and can be named, dressed and given a bed.

### Decay (bonded cats only)
- For every full 24 h without logging in **and** feeding, bonded cats lose bonding by rarity: Common -2, Uncommon -1.5, Rare -1, Epic -0.75, Legendary -0.5 *(tunable)*. Bonding is a decimal.
- Visitor cats (never bonded) never decay.
- Wrong bed (bed tier below cat tier): -1 per 24 h *(tunable)*.
- Below 5 the cat leaves (`left`). Its items return to inventory; its leftover bonding keeps its return chance high.
- **Cat-sitter token:** earned once per 7 feeding days, max 2 held, never sold. Spent automatically to skip one missed day of decay.
- **Leave warning:** when the app closes, schedule a local notification: "If you don't come back within 24 hours, <cat name> will leave." It names the first cat that would leave.
- Decay is computed lazily on login from `last_fed_at`; no cron needed. Built 2026-12-19 (`App\Services\Decay`); `/state` returns `decay` (missed periods, tokens used, cats that left) and `leave_warning`.
- **Winning bonding back** (built 2026-12-19): petting a resident (cat card, "Pet") restores `petting.bonding` (0.5) once per `petting.cooldown_hours` (20) per cat, up to 10. `POST /cats/{cat}/pet`.

## Beds
- Every bonded cat needs its own bed. Bed tiers match rarities; a cat needs a bed of its tier or higher.
- Rarer beds cost more gold.
- **Bed blueprints:** Common to Epic beds can also be crafted with mini-game tokens. Legendary beds are bought, with the gold price reachable by free players.
- **Bed spots** (owner 2026-12-19): residents = opened bed spots (`users.bed_spots`, start 1). A spot is bought as a right-side yard step (`expansion.right`, 600 gold, max 3 steps, so up to 4 residents) and comes with a Cozy box. Beds bought or made go to the inventory; the player swaps one in from the cat card → Dress up → Bed (the old bed goes back). Empty spots show the best free beds. `POST /yard/expand {side}`.
- **1 bed = 1 cat** (owner 2026-12-19). New players get one free Cozy box. Beds are placed automatically: higher-tier cats get the cheapest free bed of their tier or higher, else the best one left.
- **No free bed at 10 bonding** (owner 2026-12-19): the player is told, and may buy a bed or let a resident go (the resident's bed goes back to inventory; it leaves with bonding 4). If neither happens before the coin is collected, the waiting cat loses `bonding.no_room_penalty` (1) and goes home. It keeps visiting.
- Letting a cat go: from the cat card, "Let go" (tap twice). `POST /cats/{cat}/release {for?}`.

## Dress-up (built 2026-12-19)
- Each resident wears one head item (shop tab Accessories, type `accessory`) and one neck item (tab Clothes, type `clothing`). Cosmetic only; gold prices in `catalog.accessory` / `catalog.clothing`.
- Owned items live in the inventory; wearing takes one out, swapping or taking off puts it back; a cat that leaves (let go or decay) gives its items back. `PATCH /cats/{cat} {head, neck}`.
- Art: `art/blender/porch/accessories.py` (built in head-bone space), `render_accessory.py` (cat body as holdout so hidden parts are cut), `pack_accessories.py` (352 px sprites + anchors + shop icons). The client moves each sprite from its rest head anchor to every frame's head anchor, so one sprite per body type and direction fits all 19 animations.
- Sleeping: residents hop into their bed and lie down with z's; beds have a front layer (`render_bed_fronts.py`).

## Yard
- Starts with one food spot.
- Expansion (owner 2026-12-19): each side grows up to 3 times (`expansion.*.max_steps`). Left step = one more food bowl (400 gold, `users.yard_left_steps`); right step = one bed spot with a Cozy box (600 gold). Gold only for now; no effect on rarity odds.
- Players place, move and remove items.

## Daily
- **Morning gift:** each bonded cat leaves a small gift once per real day on first open (gold, a blueprint token, or rarely a cosmetic).
  Built 2026-12-19: once per `morning_gift.cooldown_hours` (20) gift boxes appear by the residents' beds (`/state.gifts_waiting`); one tap opens all (`POST /gifts/claim`). Each cat gives gold by rarity and, 30% of the time, 2 food of its tier. Blueprint tokens and cosmetics come with those features.

## Blueprints and mini-games
1. Pick an item from the blueprint list (e.g. a hat).
2. Play that item type's mini-game: yarn untangling for clothes, blocks for yard items, and so on.
3. Each win gives 1 token; 10 tokens make the item.
- Mini-games are very simple, 30-90 s time-killers. Daily token cap *(tunable: 10/day)*.
- MVP ships one mini-game (yarn untangling).
- Built 2026-12-19: "Make" button in the tray. Blueprints for 8 clothes/accessories and Common-Epic beds; tokens per item scale with value (`blueprints.items`, 3-20), 10 wins/day (UTC). Yarn = planarity puzzle: the server builds a graph from 5 crossing lines (10 balls, 15 strands), scrambles it on a circle, and checks the submitted layout itself (no crossings, no ball on a strand, min 3 s). `GET /blueprints`, `POST /blueprints/{item}/start` (choose), `POST /minigames/start`, `POST /minigames/result {session, positions}`. Progress per item is kept when switching.

## Album
Every cat ever seen: picture, rarity, bonding, visit count. Unseen cats show as silhouettes with hints.
Built 2026-12-19: `GET /album`, "Album" button in the tray. Seen = any visit (fed or not) or a player_cats row. Unseen cats show a silhouette, rarity and "Loves the <favorite toy>". Thumbnails: `client/scripts/make-thumbs.py`.

## Economy
| Currency | Earned by | Spent on |
|---|---|---|
| gold | cat visits, morning gifts, mini-games (via crafting), rewarded videos | everything, incl. food and toys |
There is no paid currency, purchase or subscription (owner 2026-12-19: no Play merchant in Georgia). Income is rewarded videos only.

## Rewarded videos (built 2026-12-19, flag `ADS_ENABLED`, off)
- Opt-in only, never shown unasked. Placements and daily caps (UTC) in `config/porchlings.php` `ads.placements`:
  - **Gold**: green "▶ +30" button in the Shop header; 5/day.
  - **Double gift**: after opening the morning gifts, a "Double the gifts?" question (No thanks / ▶); the gift's gold once more; 1/day (once per gift).
  - **Coin x2** (owner idea): after collecting a Rare/Epic/Legendary cat's coin, a small green "▶ +N" chip floats there for 5 s (no dialog; ignoring it is the default). The coin's gold once more; once per coin, within 5 min of collecting; 5/day. `POST /yard/collect` returns `double` when it is on offer; `POST /ads/start {placement: visit_double, visit_id}`.
  - **Token**: "▶ +1 token" in Make things when a blueprint is chosen; 3/day on top of the 10 mini-game wins; a token that completes a set makes the item.
- Flow: `POST /ads/start {placement}` -> view id; the client passes it to AdMob as SSV `custom_data` (and the player id as `user_id`); AdMob calls `GET /ads/callback` signed with Google's keys; the server checks the signature, the player, the cap and that the view is < 30 min old, then grants through the ledger (reason `ad`) or crafting. `GET /ads/{id}` is polled by the client. Each AdMob `transaction_id` counts once.
- Test servers: `ADS_FAKE=true` adds `POST /ads/{id}/complete` (grants without SSV, since Google's demo ads never call back). Never on the live server.
- Client: `@capacitor-community/admob`, UMP consent before the first ad, max ad content rating G (fits PEGI 3), "Ad privacy choices" in Settings where consent rules require it. Demo app id / ad unit until the real AdMob app exists (`admob_app_id` in Android strings.xml, `VITE_ADMOB_REWARDED_UNIT`).

## Social (later)
- View a friend's yard and cats.
- Send one gift a day to each friend (e.g. a food pack).
- Leave a preset reaction (paw, heart, "so cozy!") on a friend's yard, shown when they next log in. No free text, no chat.
- Cat names visible to others pass a profanity filter.

## Architecture
- **Client (Phaser + TS, Capacitor):** renders the yard, animations, taps, shop UI. Holds no authoritative state.
- **Session tick:** while open, the client calls `POST /api/v1/yard/tick` every 15-30 s; the server rolls visits and returns new visitors and gold. Rate limited.
- **Server (Laravel):** all RNG, gold, bonding and purchases. Every currency change goes in a ledger.
- **Config:** cats, items, prices, odds in DB/config for balancing without deploys. Admin panel (Filament or simple Inertia).
- **Art:** Claude models write code and animation logic, but don't produce raster art. Pipeline (vector-in-code, image generator, or artist) is chosen with the design mockups.

## Data model
| Table | Holds |
|---|---|
| users | account, sign-in method, locale, last_login_at, last_fed_at, sitter_tokens |
| wallets | gold |
| currency_ledger | every change: amount, reason (visit, ad, purchase, shop, gift), time |
| cats | catalog: name, rarity, art, gold range, favorite_item_id |
| items | catalog: type (food, bed, toy, decor, clothing, accessory, expansion), tier, gold price, odds bonus |
| inventory | player items and counts |
| yard_slots | position, item, food left |
| player_cats | bonding (decimal), status (visitor, bonded, left), name, bed, worn items, visit count |
| visits | cat, food, time, gold left, collected |
| daily_gifts | cat, date, gift |
| blueprints / blueprint_progress | item, mini-game type, tokens needed / tokens collected, daily cap |
| ad_rewards | rewarded views: placement, status (pending/granted/refused), AdMob transaction id, reward |
| friendships, friend_gifts, yard_reactions | later phase |

## API (JSON, /api/v1)
| Method | Path | Does |
|---|---|---|
| POST | /auth/guest, /auth/google | create or sign in |
| GET | /state | yard, cats, balances; applies missed-day decay |
| POST | /yard/tick | new visitors and gold |
| POST | /yard/feed | choose food for a visiting cat |
| POST | /yard/collect | collect gold |
| POST | /yard/place, /yard/remove | place or remove items |
| POST | /cats/{id}/pet | petting |
| POST | /cats/{id}/release | let a resident go, optionally to make room for a waiting cat |
| POST | /yard/expand | open the left or right side |
| PATCH | /cats/{id} | name, bed, clothes |
| POST | /shop/buy | buy with gold |
| GET | /album | album |
| POST | /blueprints/{id}/start, /minigames/result | crafting |
| POST | /ads/start | start a rewarded view (placement) |
| GET | /ads/{id} | view status and reward |
| GET | /ads/callback | AdMob SSV (signed, no token) |

## Testing
- Server: Pest; every formula and currency operation tested.
- Balance simulation: 1,000 virtual players; report time to first Rare/Epic/Legendary and first bonded cat.
- Client: Playwright at phone sizes with screenshots on PRs; Firebase Test Lab before releases.

## Store requirements
- Target audience 13+, age gate on first launch, listing not aimed at children.
- Privacy Policy + Data safety: account, ad id (AdMob), crash logs.
- New closed test needs 12+ testers for 14 days on new personal accounts; start with the first build.
