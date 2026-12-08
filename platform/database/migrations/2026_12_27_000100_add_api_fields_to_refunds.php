<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refund records made through the API: by a key (no merchant user), test-mode ones kept apart, free metadata.
        Schema::table('refunds', function (Blueprint $table) {
            $table->boolean('livemode')->default(true)->after('merchant_id');
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->unsignedBigInteger('api_key_id')->nullable()->after('created_by');
            $table->json('metadata')->nullable()->after('memo');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropColumn(['livemode', 'api_key_id', 'metadata']);
        });
    }
};
