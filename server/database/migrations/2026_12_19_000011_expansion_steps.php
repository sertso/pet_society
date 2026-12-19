<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner 2026-12-19: each right-side step is one bed spot with a box (max 3), each left-side
     * step one more food bowl (max 3). bed_spots = 1 starter + right steps; yard_left_steps counts bowls.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('yard_left_steps')->default(0);
        });
        DB::table('users')->where('yard_left', true)->update(['yard_left_steps' => 1]);
        // Nobody loses a resident: keep a spot for each, otherwise cap at the new maximum (4).
        $max = 1 + (int) config('porchlings.expansion.right.max_steps', 3);
        DB::table('users')->orderBy('id')->each(function ($u) use ($max) {
            $residents = DB::table('player_cats')->where('user_id', $u->id)->where('status', 'bonded')->count();
            // A right side bought under the old rules counts as one right step.
            $spots = max(1, $residents, min((int) $u->bed_spots, $max), $u->yard_right ? 2 : 1);
            DB::table('users')->where('id', $u->id)->update(['bed_spots' => $spots, 'yard_right' => $spots > 1]);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('yard_left_steps'));
    }
};
