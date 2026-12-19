<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('auth_provider')->default('guest');
            $table->string('locale', 10)->default('en');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_fed_at')->nullable();
            $table->unsignedTinyInteger('sitter_tokens')->default(0);
            $table->timestamp('last_visit_ended_at')->nullable();
            $table->unsignedBigInteger('first_bond_cat_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['auth_provider', 'locale', 'last_login_at', 'last_fed_at', 'sitter_tokens', 'last_visit_ended_at', 'first_bond_cat_id']);
        });
    }
};
