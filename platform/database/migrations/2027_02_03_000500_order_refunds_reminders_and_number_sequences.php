<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terminal and business card orders:
 *  - refund tracking: an order canceled after its payment owes the agent a refund (pending → refunded on a date);
 *  - reminders: the payment reminder steps already mailed (see Billing\OrderDunning);
 * and number_sequences, the counters that hand out document numbers (O-0001, BC-0001) without collisions.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['terminal_orders', 'business_card_orders'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('refund_status', 16)->nullable()->index();   // null, pending, refunded
                $table->unsignedInteger('refund_amount_jpy')->nullable();
                $table->date('refunded_on')->nullable();
                $table->string('refund_note')->nullable();
                $table->json('reminders')->nullable();                      // step => ISO time sent (or "skipped")
            });
        }
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('name', 32)->primary();
            $table->unsignedBigInteger('value')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
        foreach (['terminal_orders', 'business_card_orders'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['refund_status']);
                $table->dropColumn(['refund_status', 'refund_amount_jpy', 'refunded_on', 'refund_note', 'reminders']);
            });
        }
    }
};
