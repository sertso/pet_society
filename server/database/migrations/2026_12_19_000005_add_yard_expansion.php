<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Yard expansions (config porchlings.expansion): left adds a food bowl, right adds bed spots.
            $table->boolean('yard_left')->default(false);
            $table->boolean('yard_right')->default(false);
        });
        Schema::table('visits', function (Blueprint $table) {
            // Which food bowl the visitor eats from (0 = first bowl).
            $table->unsignedTinyInteger('bowl')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['yard_left', 'yard_right']);
        });
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('bowl');
        });
    }
};
