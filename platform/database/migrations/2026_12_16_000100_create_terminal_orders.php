<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Terminal orders by agents (仕入れ): order → invoice (bank transfer) → payment confirmed →
 * serials assigned → shipped → arrival confirmed. Prices and issuer are copied onto the
 * order, so later master changes do not alter an issued invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // O-0001 (invoice OI-0001)
            $table->foreignId('agent_id')->constrained();
            $table->unsignedBigInteger('ordered_by')->nullable(); // agent user
            $table->unsignedInteger('quantity');
            $table->json('lines');                                // [{label, qty, unit, amount, tax_rate}]
            $table->json('taxes');                                // {"0.1000": {base, tax}}
            $table->unsignedInteger('subtotal_jpy');
            $table->unsignedInteger('tax_jpy');
            $table->unsignedInteger('total_jpy');
            $table->json('ship_to');                              // name, postal, address, phone
            $table->json('issuer');
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 16)->default('unpaid');      // unpaid, paid, preparing, shipped, delivered, canceled
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->string('carrier', 32)->nullable();
            $table->string('tracking_no', 64)->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['agent_id', 'id']);
            $table->index('status');
        });
        Schema::table('terminals', function (Blueprint $table) {
            $table->foreignId('terminal_order_id')->nullable()->after('owner_agent_id')->constrained('terminal_orders');
        });
    }

    public function down(): void
    {
        Schema::table('terminals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terminal_order_id');
        });
        Schema::dropIfExists('terminal_orders');
    }
};
