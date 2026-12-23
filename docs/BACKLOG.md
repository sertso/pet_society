# Backlog

Priority order. Take the top unblocked item. Mark blockers inline. Owner-only items are marked (owner).

## P0: foundation
1. (owner) Buy porchlings.com and porchlings.app; reserve @porchlings handles silently.
2. (owner) Paste the project instructions into Claude project settings.
3. ~~Design + art pipeline~~ DONE 2026-12-19: owner approved toy-like 3D renders from code-built Blender (art/blender). 15 MVP cats, 19 shared animations, 26 yard items, hat overlay.
4. Balance simulation DONE (porchlings:simulate, docs/BALANCE.md). Owner kept the current pace (2026-12-19).
5. ~~Laravel 13 API skeleton~~ DONE (server/): guest auth, ledger, catalog from config, visits/feed/collect, shop, yard place, Pest, CI. Google sign-in server side DONE (POST /auth/google, /auth/google/link; stores only Google `sub`), logout, DELETE /account. OAuth clients created by owner 2026-12-19 (ids in server/.env.example and client/.env.example; Android client has the debug SHA-1 only: add upload + Play signing SHA-1 before Play testing). Left: client sign-in via Credential Manager (`serverClientId` = web client id; not legacy GoogleSignIn); optional server nonce.
6. Phaser + TS + Capacitor client skeleton: isometric yard scene + API client DONE (client/). Capacitor Android + CI debug APK DONE. All 15 MVP cat atlases (~2.5 MB each, ~38 MB) ship inside the app for now (plain git). Revisit before more cats: download on demand or Play Asset Delivery.

6b. Graphics upgrade (owner request 2026-12-22): sharp canvas and soft models for all 15 cats DONE 2026-12-23 (`art/blender/porch/soft.py`), hats and neck items refitted. New soft yard, all 16 sizes at 1.5x resolution, DONE 2026-12-23 (`art/blender/porch/yard.py`). Next, ask the owner first: items (beds, bowls, toys), UI and effects in the same quality.
6c. Bug (found by QA 2026-12-23, older than the graphics work): a tap on the "wants to live here!" dialog also reaches the coin behind it, so the player can lose the chance to buy a bed. Check the other HTML dialogs too (Phaser `input.windowEvents`?).

## P1: MVP
7. Visits: /yard/tick, rarity roll, cat walk-in, feed choice, gold drop and collect.
8. Bonding + satisfaction table, fast first bond, scripted early Rare/Epic.
9. Bonded cats: naming (profanity filter), beds, wrong-bed decay, daily decay by rarity, leaving, Cat-sitter tokens. Server DONE 2026-12-19 (PATCH /cats/{cat}, lazy decay on /state). Client: bonded cats sleep in the yard and can be named (DONE). Left: bed picker screen, replace the starter name blocklist with a maintained multi-language list, way to regain bonding (open question in GAME_DESIGN).
10. ~~Album with silhouettes and favorite-toy hints.~~ DONE 2026-12-19.
11. Shop + inventory + placing items; yard expansion.
12. Morning gift; petting. DONE 2026-12-19 (gift boxes by beds; petting +0.5 bonding/day). Leave-warning local notification DONE 2026-12-19 (client/src/leaveWarning.ts, native only, inexact; asks permission when the first cat bonds).
13. ~~Blueprints + yarn-untangling mini-game + bed blueprints.~~ Done 2026-12-19. Next: more mini-games (blocks for yard items), blueprint token in the morning gift.
14. ~~Rewarded ads with SSV (flag off).~~ Built 2026-12-19: gold, double gift, blueprint token (docs/GAME_DESIGN.md). AdMob app + rewarded unit created by owner 2026-12-19 (ids in strings.xml, server config, client/.env.example; test builds keep Google's demo unit). Left (owner): AdMob payment info (apps stay unreviewed without it), SSV URL on the unit, GDPR message, rating G; release build with `VITE_ADMOB_REWARDED_UNIT`; then `ADS_ENABLED`. Data safety + privacy policy must list the advertising id.
15. Age gate, Privacy Policy, Data safety draft; Play listing draft (policy-checker). Release blockers found 2026-12-19:
    - ~~In-app Settings: delete account + Player ID~~ DONE 2026-12-19 (gear icon, two-tap confirm).
    - ~~Public web page for deletion requests~~ DONE 2026-12-19: `/delete-account` on the API host (email request, no reinstall needed). URL into Play Console. A Player ID alone is not proof of ownership: verify by Google sign-in, or by a code shown in the app's Settings. Guests who lost the app have no other data path; say so in the privacy policy.
    - ~~Privacy policy~~ DONE 2026-12-19: `/privacy` on the API host, linked from in-app Settings; contact email in config `porchlings.legal`. Move both pages to porchlings.com once bought. Was: account id / Google sub, gameplay data, cat names, retention, deletion, contact.
    - Data safety: User IDs, App interactions, Other user-generated content: collected, not shared; encrypted in transit; deletion supported.
    - Keep listing/art clearly 13+ (Play may review cozy games as child-directed).
16. First closed-test build to Play internal/closed track; collect 12+ testers.

## P2: later
17. Friend visits, daily friend gifts, preset reactions.
18. ~~Paid currency store + Cat Club subscription~~ dropped 2026-12-19 (no Play merchant in Georgia).
19. Cat personality; more mini-games; seasonal cats; coat variants; photo mode.
20. iOS build; more languages.
