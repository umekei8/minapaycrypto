<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business card orders by agents (名刺発注): order → bank transfer → payment confirmed →
 * in production → shipped. Prices, the card content, the ship-to and the payee are copied
 * onto the order, so later changes do not alter a placed order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_card_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // BC-0001
            $table->foreignId('agent_id')->constrained();
            $table->unsignedBigInteger('ordered_by')->nullable(); // agent user
            $table->unsignedInteger('quantity');                  // boxes (個)
            $table->unsignedInteger('unit_price_jpy');            // tax-inclusive
            $table->unsignedInteger('subtotal_jpy');              // tax-inclusive
            $table->unsignedInteger('shipping_jpy');              // tax-inclusive
            $table->unsignedInteger('total_jpy');                 // tax-inclusive
            $table->unsignedInteger('tax_jpy');                   // consumption tax included in the total
            $table->json('card');                                 // name_ja, name_en, email, company_ja, company_en, postal, address_ja, address_en
            $table->json('ship_to');                              // name, postal, address, phone
            $table->json('payee');                                // operator company and bank account at the time of the order
            $table->date('due_on');
            $table->string('status', 16)->default('unpaid');      // unpaid, paid, producing, shipped, canceled
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->dateTime('producing_at')->nullable();
            $table->string('carrier', 32)->nullable();
            $table->string('tracking_no', 64)->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['agent_id', 'id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_card_orders');
    }
};
