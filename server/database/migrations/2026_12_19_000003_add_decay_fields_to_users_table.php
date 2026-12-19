<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Decay is applied lazily; whole missed periods before this moment are already counted.
            $table->timestamp('decay_applied_until')->nullable();
            // Cat-sitter tokens are earned per distinct feeding day.
            $table->unsignedInteger('feeding_days')->default(0);
            $table->date('last_feeding_day')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['decay_applied_until', 'feeding_days', 'last_feeding_day']);
        });
    }
};
