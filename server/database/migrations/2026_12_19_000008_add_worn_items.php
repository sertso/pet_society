<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dress-up: one head item (accessory) and one neck item (clothing) per resident cat.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_cats', function (Blueprint $table) {
            $table->foreignId('head_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('neck_item_id')->nullable()->constrained('items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('player_cats', function (Blueprint $table) {
            $table->dropConstrainedForeignId('head_item_id');
            $table->dropConstrainedForeignId('neck_item_id');
        });
    }
};
