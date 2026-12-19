<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Opened bed spots: one resident each. A new spot comes with a Cozy box; better beds
            // wait in the inventory until the player puts one on a spot.
            $table->unsignedInteger('bed_spots')->default(1);
        });
        // Existing players keep every spot they already had (one per bed they own, up to the room).
        $room = (int) config('porchlings.yard.bed_room');
        $rightRoom = (int) config('porchlings.expansion.right.bed_room', 0);
        DB::table('users')->orderBy('id')->each(function ($u) use ($room, $rightRoom) {
            $bonded = DB::table('player_cats')->where('user_id', $u->id)->where('status', 'bonded');
            $assigned = (clone $bonded)->whereNotNull('bed_item_id')->count();
            $residents = $bonded->count();
            $free = (int) DB::table('inventory')->join('items', 'items.id', '=', 'inventory.item_id')
                ->where('inventory.user_id', $u->id)->where('items.type', 'bed')->sum('inventory.count');
            $max = $room + ($u->yard_right ? $rightRoom : 0);
            DB::table('users')->where('id', $u->id)->update(['bed_spots' => max(1, min(max($assigned + $free, $residents), $max))]);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('bed_spots'));
    }
};
