<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A requested payout account, encrypted like merchants.bank_account (the fields column only keeps masked values).
        Schema::table('merchant_change_requests', function (Blueprint $table) {
            $table->text('bank_account')->nullable()->after('fields');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_change_requests', function (Blueprint $table) {
            $table->dropColumn('bank_account');
        });
    }
};
