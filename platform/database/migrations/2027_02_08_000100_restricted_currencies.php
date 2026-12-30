<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Currencies offered only to merchants the operator allows one by one (USDT on TRON, for merchants
 * outside Japan): currencies.restricted marks them, merchants.allowed_currencies lists the allowed ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table) {
            $table->boolean('restricted')->default(false)->after('enabled');
        });
        Schema::table('merchants', function (Blueprint $table) {
            $table->json('allowed_currencies')->nullable()->after('enabled_currencies');
        });
    }

    public function down(): void
    {
        Schema::table('merchants', fn (Blueprint $table) => $table->dropColumn('allowed_currencies'));
        Schema::table('currencies', fn (Blueprint $table) => $table->dropColumn('restricted'));
    }
};
