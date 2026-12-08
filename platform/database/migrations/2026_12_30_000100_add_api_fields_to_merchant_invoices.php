<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Invoices made through the API: test-mode ones kept apart, made by a key, free metadata.
        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->boolean('livemode')->default(true)->after('merchant_id');
            $table->unsignedBigInteger('api_key_id')->nullable()->after('created_by');
            $table->json('metadata')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->dropColumn(['livemode', 'api_key_id', 'metadata']);
        });
    }
};
