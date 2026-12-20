<?php

// Balance numbers live here (CLAUDE.md: never hard-coded in logic). Tune via the balance simulation.
return [

    // Tiers 1..5 map to rarities.
    'rarities' => [
        'common' => ['tier' => 1, 'base_odds' => 50, 'gold' => [1, 3], 'daily_decay' => 2.0],
        'uncommon' => ['tier' => 2, 'base_odds' => 27, 'gold' => [4, 8], 'daily_decay' => 1.5],
        'rare' => ['tier' => 3, 'base_odds' => 13, 'gold' => [10, 20], 'daily_decay' => 1.0],
        'epic' => ['tier' => 4, 'base_odds' => 7, 'gold' => [30, 50], 'daily_decay' => 0.75],
        'legendary' => ['tier' => 5, 'base_odds' => 3, 'gold' => [80, 120], 'daily_decay' => 0.5],
    ],

    // w_c = (1 + k * bonding) * (1 + fav_c)
    'cat_pick' => [
        'bonding_k' => 0.2, // owner test 2026-12-19: 0.5 made one common cat come again and again
        'favorite_toy_bonus' => 1.0,
    ],

    // Bonding change by (food tier - cat tier), clamped to the table's range.
    'bonding' => [
        'min' => 0,
        'max' => 10,
        'bonded_at' => 10,
        'leaves_below' => 5,
        'by_tier_diff' => [-4 => -1, -3 => -1, -2 => 0, -1 => 0, 0 => 1, 1 => 2, 2 => 3, 3 => 3, 4 => 3],
        'first_bond_multiplier' => 3,
        // Owner 2026-12-19: a cat at full bonding with no free bed waits; if the player does not let
        // another cat go before collecting its coin, it loses this much bonding.
        'no_room_penalty' => 1,
    ],

    // Gold a fed cat leaves is its rarity's gold range times this factor, by (food tier - cat tier).
    // Owner 2026-12-19: cheap food for a rare cat must not pay like matched food, but still beat a common.
    // Food above the cat's tier pays like matched food. Never below 1 gold.
    'gold_by_tier_diff' => [0 => 1.0, -1 => 0.6, -2 => 0.4, -3 => 0.3, -4 => 0.2],

    // Daily decay of bonded cats (rates per rarity are in 'rarities.*.daily_decay').
    'decay' => [
        'period_hours' => 24,
        'wrong_bed' => 1.0, // extra loss per period when the bed tier is below the cat tier
    ],

    'sitter' => [
        'every_feeding_days' => 7, // one token per this many distinct feeding days
        'max_tokens' => 2,
    ],

    // Bonded cat names: the only player text others may see, so it is filtered.
    'names' => [
        'min' => 1,
        'max' => 16,
    ],

    'visits' => [
        // A new visitor may arrive this many seconds after the previous one left.
        'interval_seconds' => 20,
        // A visitor that is not fed within this time walks away.
        'patience_seconds' => 120,
    ],

    // Food is sold in packs of this many; a food item's 'gold' is the price of one pack.
    // Owner 2026-12-19: 10 kibble for 5 gold (was 5 for 5), so feeding commons ends in profit.
    'food_pack' => 10,

    // Catalog prices (gold). Food and toys are gold-only (CLAUDE.md).
    'catalog' => [
        'food' => [ // price per pack of 'food_pack'
            'food_common' => ['name' => 'Kibble', 'tier' => 1, 'gold' => 5],
            'food_uncommon' => ['name' => 'Tuna bites', 'tier' => 2, 'gold' => 20],
            'food_rare' => ['name' => 'Chicken drumstick', 'tier' => 3, 'gold' => 50],
            'food_epic' => ['name' => 'Salmon plate', 'tier' => 4, 'gold' => 140],
            'food_legendary' => ['name' => 'Golden fish', 'tier' => 5, 'gold' => 350],
        ],
        // Dress-up (owner 2026-12-19). Cosmetic only, gold for now. Head items are 'accessory',
        // neck items 'clothing' (shop tabs Accessories / Clothes). Sprites: art/blender/porch/accessories.py.
        'accessory' => [
            'hat_bow' => ['name' => 'Pink bow', 'gold' => 60],
            'hat_beanie' => ['name' => 'Cozy beanie', 'gold' => 120],
            'hat_flowers' => ['name' => 'Flower crown', 'gold' => 200],
            'hat_crown' => ['name' => 'Little crown', 'gold' => 900],
        ],
        'clothing' => [
            'neck_collar' => ['name' => 'Bell collar', 'gold' => 50],
            'neck_bowtie' => ['name' => 'Bow tie', 'gold' => 80],
            'neck_bandana' => ['name' => 'Bandana', 'gold' => 100],
            'neck_scarf' => ['name' => 'Striped scarf', 'gold' => 150],
        ],
        'toy' => [
            // odds_bonus multiplies base rarity odds: w_r = base_r * (1 + bonus_r)
            'toy_yarn' => ['name' => 'Yarn ball', 'gold' => 30, 'odds_bonus' => ['uncommon' => 0.10, 'rare' => 0.10]],
            'toy_mouse' => ['name' => 'Toy mouse', 'gold' => 40, 'odds_bonus' => ['uncommon' => 0.15, 'rare' => 0.10]],
            'toy_bell_ball' => ['name' => 'Bell ball', 'gold' => 60, 'odds_bonus' => ['rare' => 0.20, 'epic' => 0.10]],
            'toy_box' => ['name' => 'Cardboard box', 'gold' => 80, 'odds_bonus' => ['rare' => 0.20, 'epic' => 0.15]],
            'toy_feather' => ['name' => 'Feather wand', 'gold' => 150, 'odds_bonus' => ['epic' => 0.30, 'legendary' => 0.20]],
            'toy_scratch_post' => ['name' => 'Scratching post', 'gold' => 300, 'odds_bonus' => ['epic' => 0.30, 'legendary' => 0.40]],
        ],
        'bed' => [
            'bed_common' => ['name' => 'Cozy box', 'tier' => 1, 'gold' => 20],
            'bed_uncommon' => ['name' => 'Round cushion', 'tier' => 2, 'gold' => 80],
            'bed_rare' => ['name' => 'Wicker basket', 'tier' => 3, 'gold' => 250],
            'bed_epic' => ['name' => 'Cat tent', 'tier' => 4, 'gold' => 700],
            'bed_legendary' => ['name' => 'Royal cushion', 'tier' => 5, 'gold' => 2000],
        ],
    ],

    // Cats: slug => [name, rarity, favorite toy]. Slugs match art/blender/porch/looks.py.
    'cats' => [
        'ginger_tabby' => ['Ginger', 'common', 'toy_yarn'],
        'smokey' => ['Smokey', 'common', 'toy_box'],
        'midnight' => ['Midnight', 'common', 'toy_mouse'],
        'tuxedo' => ['Tux', 'common', 'toy_bell_ball'],
        'cream_tabby' => ['Biscuit', 'common', 'toy_yarn'],
        'calico' => ['Patches', 'uncommon', 'toy_mouse'],
        'silver_tabby' => ['Silver', 'uncommon', 'toy_feather'],
        'leopard' => ['Pepper', 'uncommon', 'toy_scratch_post'],
        'blue_british' => ['Earl', 'uncommon', 'toy_box'],
        'siamese' => ['Mochi', 'rare', 'toy_feather'],
        'snowball' => ['Snowball', 'rare', 'toy_yarn'],
        'maine_coon' => ['Bear', 'rare', 'toy_scratch_post'],
        'lavender' => ['Lavender', 'epic', 'toy_bell_ball'],
        'mint' => ['Minty', 'epic', 'toy_feather'],
        'moon_cat' => ['Luna', 'legendary', 'toy_scratch_post'],
    ],

    'yard' => [
        'max_slots' => 12, // grows with yard expansion later; expansion never changes odds
        'size' => 8,       // tiles per side for x/y validation
        'bowls' => 1,      // visitors at the same time
    ],

    // Yard expansion (gold). Never changes odds.
    // Owner 2026-12-19: each side grows up to 3 times. Left: +1 food bowl per step. Right: +1 bed
    // spot per step, which comes with a Cozy box (1 bed spot = 1 resident; better beds are swapped in).
    'expansion' => [
        'left' => ['gold' => 400, 'max_steps' => 3],
        'right' => ['gold' => 600, 'max_steps' => 3, 'bed' => 'bed_common'],
    ],

    // Morning gift: once per cooldown each resident cat leaves gold (by rarity) and sometimes
    // a little food of its own tier. Shown as gift boxes by the beds on the first open of the day.
    'morning_gift' => [
        'cooldown_hours' => 20,
        'gold' => ['common' => [2, 4], 'uncommon' => [4, 7], 'rare' => [6, 10], 'epic' => [10, 16], 'legendary' => [15, 25]],
        'food_chance' => 0.3,
        'food_count' => 2,
    ],

    // Petting a resident cat restores a little bonding, once per cooldown per cat (lost bonding can be won back).
    'petting' => [
        'bonding' => 0.5,
        'cooldown_hours' => 20,
    ],

    // Album: a cat shows its picture and name once its bonding reached this (owner 2026-12-19:
    // a first visit alone revealed the whole album in two hours). Below it: silhouette + hint.
    'album' => ['reveal_bonding' => 5],

    // Blueprints: pick an item, win mini-games for tokens, enough tokens make the item.
    // Tokens per item scale with its gold value; Legendary beds have no blueprint (bought only).
    'blueprints' => [
        'daily_wins' => 10,          // token cap per day (UTC)
        'session_minutes' => 30,     // a started game must be finished within this time
        'min_seconds' => 3,          // faster "wins" are rejected
        'items' => [
            'bed_common' => 3, 'bed_uncommon' => 6, 'bed_rare' => 10, 'bed_epic' => 20,
            'neck_collar' => 5, 'hat_bow' => 5, 'neck_bowtie' => 6, 'neck_bandana' => 6,
            'hat_beanie' => 8, 'neck_scarf' => 8, 'hat_flowers' => 10, 'hat_crown' => 20,
        ],
    ],

    // Yarn untangling: a planar graph made from crossing lines, scrambled on a circle.
    'yarn' => [
        'lines' => 5,              // 5 lines -> 10 yarn balls, 15 strands
        'min_node_gap' => 0.03,    // balls closer than this (unit square) count as overlapping
        'min_edge_gap' => 0.012,   // a ball this close to a strand it doesn't belong to counts as touching
    ],

    // Rewarded ads (the only income: owner 2026-12-19, no paid currency). Opt-in only, daily caps,
    // reward granted by the server after AdMob's server-side verification (SSV) callback.
    // Off until the owner approves (CLAUDE.md). ADS_FAKE grants without SSV: test servers only.
    'ads' => [
        'enabled' => (bool) env('ADS_ENABLED', false),
        'fake' => (bool) env('ADS_FAKE', false),
        'pending_minutes' => 30,   // an ad started but not verified within this time is dropped
        'verifier_keys_url' => 'https://www.gstatic.com/admob/reward/verifier-keys.json',
        // Our rewarded ad unit ids (ca-app-pub-<publisher>/<unit>, comma-separated). Callbacks for any
        // other unit are ignored, so nothing is granted until this is set.
        'ad_units' => array_values(array_filter(explode(',', (string) env('ADMOB_REWARDED_AD_UNITS',
            'ca-app-pub-6387020780570316/8794154151')))), // rewarded_main (public id)
        'placements' => [
            'gold' => ['daily' => 5, 'gold' => 30],   // "watch an ad, get 30 gold"
            'gift_double' => ['daily' => 1],          // gold of today's morning gift once more
            'token' => ['daily' => 3],                // +1 blueprint token, on top of the mini-game cap
            // Owner idea 2026-12-19: double a cat's coin right after collecting it. Offered only for these
            // rarities (a Common's 2-3 gold is not worth a video) and only for a short while after collect.
            'visit_double' => ['daily' => 5, 'rarities' => ['rare', 'epic', 'legendary'], 'minutes' => 5],
        ],
    ],

    'wallet' => [
        'starting_gold' => 50,
    ],

    'starter_items' => [
        'food_common' => 5,
        'bed_common' => 1, // the first cat's bed
    ],

    // Public legal pages (/privacy, /delete-account). The contact email is shown publicly on both.
    'legal' => [
        'contact_email' => env('PORCHLINGS_CONTACT_EMAIL') ?: 'tsotnelomidze@gmail.com', // owner chose 2026-12-19; empty never hides it
        'policy_updated' => '2026-12-19',
    ],

    // Public APK download (/download) for testers: redirects to the newest debug APK, which CI
    // publishes on the rolling GitHub release `android-latest` after every client build on main.
    'download' => [
        'apk_url' => env('PORCHLINGS_APK_URL') ?: 'https://github.com/sertso/pet_society/releases/download/android-latest/porchlings.apk',
    ],
];
