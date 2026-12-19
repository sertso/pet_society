# Porchlings

Cozy 2.5D mobile cat game. Laravel API (server-authoritative) + Phaser/TypeScript client wrapped with Capacitor.

## Read first
- `docs/BRIEF.md`: product brief, FIXED fields, decision rights. Check it before asking the owner anything.
- `docs/GAME_DESIGN.md`: mechanics, formulas, data model, API.
- `docs/BACKLOG.md`: prioritized work. Take the top unblocked item.

## Rules
- Talk to the owner (Tsotne) in Georgian. Code, commits, PRs, docs and UI source text in English.
- Never put "Pet Society" in the product. The name is Porchlings.
- Server decides all randomness, currency and bonding. The client never sends amounts.
- Every currency change goes through the ledger service; no direct balance writes.
- Balance numbers live in config/DB, never hard-coded in logic.
- No paid currency or purchases (no Play merchant in Georgia); income is opt-in rewarded ads only. Food and toys are gold-only.
- Ads stay behind the ADS_ENABLED flag, off, until the owner approves.
- No player chat, no free text visible to others except filtered cat names.
- Secrets never in code or chat; use env vars and GitHub Secrets. Never edit `.env` (a hook blocks it); edit `.env.example`.

## Workflow
- One feature per PR. Tests with every change (Pest on the server, Playwright phone-size screenshots for UI).
- Run the `reviewer` agent on every PR before merge; `qa-tester` for user-facing changes.
- Run `policy-checker` before anything touching payments, ads, accounts, personal data or store listings.
- Use `critic` on big plans (more than ~1 day of work) and on every `idea-generator` list. Max 2 rounds.
- Local dev: Windows 11 + Laragon, PHP 8.3, Laravel 13.
