# Porchlings API (Laravel 13)

Server-authoritative game API: the server decides visitors, bonding and gold; the client only sends ids.

## Run locally (Windows + Laragon or any PHP 8.3)
```
composer install
copy .env.example .env   (cp on Linux/macOS)
php artisan key:generate
php artisan migrate --seed
php artisan serve
./vendor/bin/pest
```

## Where things are
- `config/porchlings.php`: all balance numbers, the item catalog and the cat roster.
- `app/Services/Ledger.php`: the only place balances change; every change writes `currency_ledger`.
- `app/Services/VisitService.php`: visitor rolls (`w_r = base * (1 + toy bonus)`, `w_c = (1 + k*bonding) * (1 + fav)`), feeding, bonding, gold.
- `app/Support/RandomSource.php`: injectable randomness (tests script it with `fakeRandom()`).
- API: `routes/api.php` under `/api/v1` (guest auth, state, yard tick/feed/collect/place/remove, shop buy).

Not built yet (see docs/BACKLOG.md): decay and leaving, beds, album, morning gift, blueprints, ads, Google sign-in.
