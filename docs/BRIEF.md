# Porchlings: product brief

Source of truth for every agent and thread. Owner: Tsotne (talk to him in Georgian; code, commits, docs and UI source text in English).
Fields marked **FIXED** change only with the owner's explicit word. Other fields may be updated by Claude and must be noted in the daily digest.
Full game design: [GAME_DESIGN.md](GAME_DESIGN.md). Owner-facing Georgian concept doc: https://claude.ai/artifact/2VhBGoo8xqocpoBxPXa5cj

## 1. Product
- **Pitch:** A cozy 2.5D mobile game where stray cats visit your yard, you feed them, and with care they bond with you and stay.
- **Problem / for whom:** Short, calm, meaningful daily sessions for cozy-game players (core 16-35, many women, casual adults) who want collection and care without pressure to pay.
- **Market:** global, English first. Never reason from a small local market.
- **Platforms and order:** Android first, then iOS. No web version.
- **Languages:** English at launch; more after soft launch.
- **90-day targets:** D1 >= 40%, D7 >= 15%, D30 >= 6%; share of new players with a bonded cat within 24 h >= 60%; crash-free sessions >= 99.5%.

## 2. Name and brand (FIXED)
- **Name:** Porchlings (chosen 2026-12-18). Working repo name `pet_society` is legacy; "Pet Society" must never appear in the product.
- **Checks 2026-12-18:** USPTO "porchlings"/"porchling*": 0 results. TMview fuzzy: only PORCHLINK (software, cl. 9/42, different word) and PORCHING (hotels, lighting). Google Play search: no app. Not a legal clearance.
- **Domain:** porchlings.com and porchlings.app [ ] (owner buys)
- **Handles reserved silently** (@porchlings) [ ]
- **Package id:** `com.porchlings.app` (fixed once the Play app is created; never changes)

## 3. Business model (FIXED)
- Free to play. Two currencies: **gold** (earned) and a **paid currency** (bought in store; name TBD).
- Paid currency never buys a random outcome. Cat food and toys (which affect which cats come) are **gold-only**.
- Paid currency buys: beds, clothes, accessories, decor, yard expansion. Never converts to gold.
- **Ads:** rewarded only, opt-in ("watch an ad, get X gold"), daily cap. No interstitials, no banners, never forced.
- **Cosmetic subscription (Cat Club):** daily paid currency + monthly cosmetics; never better odds or advantage.
- Purchases only through Google Play Billing / StoreKit. Billing and ads are built from the start behind feature flags, **off** until the owner approves launch.
- Prices: TBD (owner decides).

## 4. Scope
**MVP**
1. Yard, cats visit (only while the game is open), choose food after arrival, collect gold.
2. 5 rarities and the cat album.
3. Bonding, naming, beds (incl. bed blueprints up to Epic), fast first bond.
4. Shop: food, beds, toys, decor, clothes, yard expansion.
5. Opt-in rewarded ads for gold (flagged off until approved).
6. Blueprints with one mini-game (yarn untangling), petting, leave-warning notification, Cat-sitter token, morning gift, favorite toy.

**Later:** friend yard visits, friend gifts, preset reactions left on a friend's yard; paid currency sales + Cat Club; cat personality; more mini-games; iOS; more languages.

**Never:** chat between players; real money buying random outcomes; forced ads; characters, names or style from other games; mentioning future plans in user-facing text before they ship.

## 5. Design
- Style: warm, cozy, slightly stylized, **not babyish** (protects the 13+ listing). 2D isometric (2.5D). Mobile-first, portrait.
- Art pipeline: TBD. Claude produces 2-3 mockups once; owner picks; then design is fixed.

## 6. Tech
- Server: Laravel 13, PHP 8.3, MySQL, Redis, Sanctum tokens. Server-authoritative economy and RNG. Local dev on Laragon (Windows 11).
- Client: Phaser + TypeScript, isometric, wrapped with Capacitor (Android, later iOS).
- Ads: Google AdMob rewarded with server-side verification. Billing: Play Billing / StoreKit with server verification.
- Notifications: Capacitor Local Notifications.
- Hosting: Laravel Cloud or Forge + VPS with auto-deploy on merge to main (TBD by cost). Errors: Sentry.
- Sign-in: guest first, then link Google (Android OAuth client from day 1); Sign in with Apple on iOS.

## 7. Legal and platform
- Store **target audience 13+** (FIXED). Content rating expected ~3+/PEGI 3 (IARC). Store listing must not target children.
- Data collected: account id, Google account (optional), ad id (with consent), purchases, crash logs. Feeds Privacy Policy and Play Data safety.
- No copyrighted content. Cat names entered by players pass a profanity filter.
- Lawyer check: optional, before public launch.

## 8. Launch and growth
- Owner already has a Google Play developer account (verified, other apps in closed testing).
- Closed test starts with the first playable build; collect 12+ testers.
- Soft launch: TBD. Public launch: TBD. No social posting before store release.
- Target search terms (draft): cozy cat game, cat collector, cute cats, cat yard, idle cat.

## 9. Decision rights
- **Owner only:** name, prices, the "never" list, public publishing, spending money, creating accounts, legal terms.
- **Claude decides and informs:** everything else that is reversible.
- Answer deadline: 4 h in owner's daytime, 10 h overnight (Asia/Tbilisi). After that, Claude applies its recommendation if reversible and marks it "decided by default".
- When blocked, never idle: ask once, move to the next backlog item, come back.
