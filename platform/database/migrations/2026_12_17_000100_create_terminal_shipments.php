<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shipping instructions (出荷指示): terminals to send to a merchant, from the referring
 * agent's stock (agent_id) or, for merchants without an agent, from the operator's stock
 * (agent_id null). The terminals are chosen when the shipment is registered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // S-0001
            $table->foreignId('merchant_id')->constrained();
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->unsignedSmallInteger('quantity');
            $table->json('ship_to');                              // name, postal, address, phone as of the instruction
            $table->date('due_on');
            $table->string('status', 16)->default('requested');   // requested, shipped, canceled
            $table->string('source', 16);                         // application, admin
            $table->unsignedBigInteger('requested_by')->nullable(); // admin user
            $table->dateTime('notified_at')->nullable();
            $table->date('shipped_on')->nullable();
            $table->string('carrier', 32)->nullable();
            $table->string('tracking_no', 64)->nullable();
            $table->string('shipped_by_type', 16)->nullable();    // agent, admin
            $table->unsignedBigInteger('shipped_by')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'due_on']);
        });
        Schema::table('terminals', function (Blueprint $table) {
            $table->foreignId('terminal_shipment_id')->nullable()->after('terminal_order_id')->constrained('terminal_shipments');
            $table->string('memo')->nullable()->after('location');   // operator memo
        });
    }

    public function down(): void
    {
        Schema::table('terminals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terminal_shipment_id');
            $table->dropColumn('memo');
        });
        Schema::dropIfExists('terminal_shipments');
    }
};
