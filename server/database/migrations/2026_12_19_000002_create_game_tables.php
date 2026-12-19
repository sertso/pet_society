<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('gold')->default(0);
            $table->unsignedBigInteger('paid')->default(0);
            $table->timestamps();
        });

        Schema::create('currency_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 8);
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('reason', 32);
            $table->nullableMorphs('source');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('type', 16); // food, bed, toy, decor, clothing, accessory, expansion
            $table->unsignedTinyInteger('tier')->nullable();
            $table->unsignedInteger('gold_price')->nullable();
            $table->unsignedInteger('paid_price')->nullable();
            $table->json('odds_bonus')->nullable(); // per rarity, toys only
            $table->timestamps();
        });

        Schema::create('cats', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('rarity', 16);
            $table->foreignId('favorite_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('count')->default(0);
            $table->unique(['user_id', 'item_id']);
            $table->timestamps();
        });

        Schema::create('yard_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('x');
            $table->smallInteger('y');
            $table->timestamps();
        });

        Schema::create('player_cats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cat_id')->constrained()->cascadeOnDelete();
            $table->decimal('bonding', 4, 2)->default(0);
            $table->string('status', 16)->default('visitor'); // visitor, bonded, left
            $table->string('name', 24)->nullable();
            $table->foreignId('bed_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->unsignedInteger('visits_count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'cat_id']);
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('food_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('status', 16)->default('arrived'); // arrived, fed, collected, left
            $table->decimal('bonding_change', 4, 2)->nullable();
            $table->unsignedInteger('gold_left')->nullable();
            $table->timestamp('arrived_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['visits', 'player_cats', 'yard_slots', 'inventory', 'cats', 'items', 'currency_ledger', 'wallets'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
