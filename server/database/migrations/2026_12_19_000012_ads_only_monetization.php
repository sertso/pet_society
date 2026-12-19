<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner 2026-12-19: no paid currency (no Play merchant in Georgia); income is rewarded ads only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_rewards', function (Blueprint $table) {
            $table->ulid('id')->primary(); // sent to AdMob as SSV custom_data
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('placement', 20);
            $table->string('status', 12)->default('pending'); // pending, granted, refused
            $table->string('transaction_id', 128)->nullable()->unique(); // AdMob's, so a callback counts once
            $table->json('reward')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'placement', 'status', 'granted_at']);
        });
        Schema::table('wallets', fn (Blueprint $t) => $t->dropColumn('paid'));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('paid_price'));
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_rewards');
        Schema::table('wallets', fn (Blueprint $t) => $t->unsignedBigInteger('paid')->default(0));
        Schema::table('items', fn (Blueprint $t) => $t->unsignedInteger('paid_price')->nullable());
    }
};
