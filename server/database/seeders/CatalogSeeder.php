<?php

namespace Database\Seeders;

use App\Models\Cat;
use App\Models\Item;
use Illuminate\Database\Seeder;

/** Catalog from config/porchlings.php. Safe to run again (upserts by slug). */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('porchlings.catalog') as $type => $items) {
            foreach ($items as $slug => $cfg) {
                Item::updateOrCreate(['slug' => $slug], [
                    'name' => $cfg['name'],
                    'type' => $type,
                    'tier' => $cfg['tier'] ?? null,
                    'gold_price' => $cfg['gold'] ?? null,
                    'paid_price' => null,
                    'odds_bonus' => $cfg['odds_bonus'] ?? null,
                ]);
            }
        }
        foreach (config('porchlings.cats') as $slug => [$name, $rarity, $favorite]) {
            Cat::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'rarity' => $rarity,
                'favorite_item_id' => Item::where('slug', $favorite)->value('id'),
            ]);
        }
    }
}
