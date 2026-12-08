<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The refund's TxHash checked against the chain: pending → matched / mismatch / not_found.
        Schema::table('refunds', function (Blueprint $table) {
            $table->string('chain_status', 16)->nullable()->after('tx_hash');
            $table->json('chain_issues')->nullable()->after('chain_status');      // which fields differ, never chain data
            $table->timestamp('chain_checked_at')->nullable()->after('chain_issues');
            $table->timestamp('chain_since')->nullable()->after('chain_checked_at');
            $table->unsignedSmallInteger('chain_attempts')->default(0)->after('chain_since');
            $table->timestamp('chain_next_check_at')->nullable()->after('chain_attempts');
            $table->index(['chain_status', 'chain_next_check_at']);
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex(['chain_status', 'chain_next_check_at']);
            $table->dropColumn(['chain_status', 'chain_issues', 'chain_checked_at', 'chain_since', 'chain_attempts', 'chain_next_check_at']);
        });
    }
};
