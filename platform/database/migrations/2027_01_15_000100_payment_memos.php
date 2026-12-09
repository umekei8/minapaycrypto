<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Free-text notes on a payment: the operator's (never shown to the merchant) and the merchant's own.
        Schema::table('payments', function (Blueprint $table) {
            $table->text('admin_memo')->nullable();
            $table->text('merchant_memo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn(['admin_memo', 'merchant_memo']));
    }
};
