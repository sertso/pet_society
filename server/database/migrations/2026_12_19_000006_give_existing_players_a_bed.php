<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// 1 bed = 1 cat (owner 2026-12-19): new players get a starter bed; give one to players created before.
return new class extends Migration
{
    public function up(): void
    {
        $bed = DB::table('items')->where('slug', 'bed_common')->value('id');
        if (! $bed) {
            return; // catalog not seeded yet (fresh database): the starter items cover new players
        }
        $owners = DB::table('player_cats')->whereNotNull('bed_item_id')->pluck('user_id')
            ->merge(DB::table('inventory')->whereIn('item_id', DB::table('items')->where('type', 'bed')->select('id'))->where('count', '>', 0)->pluck('user_id'))
            ->unique();
        foreach (DB::table('users')->whereNotIn('id', $owners)->pluck('id') as $userId) {
            DB::table('inventory')->updateOrInsert(['user_id' => $userId, 'item_id' => $bed], ['count' => 1, 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void {}
};
