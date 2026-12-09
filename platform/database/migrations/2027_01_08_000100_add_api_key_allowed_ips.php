<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional per-key allowlist of caller IPs / CIDR ranges; null = any address.
        Schema::table('api_keys', function (Blueprint $table) {
            $table->text('allowed_ips')->nullable()->after('last4');
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropColumn('allowed_ips');
        });
    }
};
