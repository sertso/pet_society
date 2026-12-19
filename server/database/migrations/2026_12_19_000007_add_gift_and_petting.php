<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_gift_at')->nullable(); // morning gift from resident cats
        });
        Schema::table('player_cats', function (Blueprint $table) {
            $table->timestamp('last_petted_at')->nullable(); // petting restores a little bonding once a day
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_gift_at'));
        Schema::table('player_cats', fn (Blueprint $table) => $table->dropColumn('last_petted_at'));
    }
};
