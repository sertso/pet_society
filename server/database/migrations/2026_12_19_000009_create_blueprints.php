<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('blueprint_item_id')->nullable()->constrained('items')->nullOnDelete(); // the item being crafted
        });
        Schema::create('blueprint_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('tokens')->default(0);
            $table->unsignedInteger('crafted')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'item_id']);
        });
        Schema::create('minigame_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->json('puzzle');
            $table->timestamp('finished_at')->nullable();
            $table->boolean('won')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'won', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minigame_sessions');
        Schema::dropIfExists('blueprint_progress');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('blueprint_item_id');
        });
    }
};
