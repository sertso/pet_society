<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// 1 bed = 1 cat (owner 2026-12-19). Players created before this get:
// - a bed of its own rarity for every cat already living with them without a bed;
// - one starter Cozy box if they have no bed at all.
return new class extends Migration
{
    public function up(): void
    {
        $beds = DB::table('items')->where('type', 'bed')->pluck('id', 'slug');
        if ($beds->isEmpty()) {
            return; // catalog not seeded yet (fresh database): the starter items cover new players
        }
        $homeless = DB::table('player_cats')->join('cats', 'cats.id', '=', 'player_cats.cat_id')
            ->where('player_cats.status', 'bonded')->whereNull('player_cats.bed_item_id')
            ->select('player_cats.id', 'cats.rarity')->get();
        foreach ($homeless as $row) {
            $bed = $beds["bed_{$row->rarity}"] ?? $beds['bed_common'] ?? null;
            if ($bed) {
                DB::table('player_cats')->where('id', $row->id)->update(['bed_item_id' => $bed]);
            }
        }

        $common = $beds['bed_common'] ?? null;
        if (! $common) {
            return;
        }
        $owners = DB::table('player_cats')->whereNotNull('bed_item_id')->pluck('user_id')
            ->merge(DB::table('inventory')->whereIn('item_id', $beds->values())->where('count', '>', 0)->pluck('user_id'))
            ->unique();
        foreach (DB::table('users')->whereNotIn('id', $owners)->pluck('id') as $userId) {
            DB::table('inventory')->updateOrInsert(['user_id' => $userId, 'item_id' => $common], ['count' => 1, 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void {}
};
