<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A merchant marks an alert as seen (確認済み): it leaves the merchant's dashboard; the operator's alert stays open. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_alerts', function (Blueprint $table) {
            $table->timestamp('merchant_ack_at')->nullable()->after('resolved_at');
            $table->unsignedBigInteger('merchant_ack_by')->nullable()->after('merchant_ack_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment_alerts', fn (Blueprint $t) => $t->dropColumn(['merchant_ack_at', 'merchant_ack_by']));
    }
};
