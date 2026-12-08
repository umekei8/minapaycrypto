<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 代理店精算: one confirmed statement per agent and month (closed at month end, settled at the end of the next month).
        // net >= 0: payment notice (支払通知書), the operator pays the agent;
        // net <  0: the monthly fee was larger than the rewards, the shortfall is invoiced to the agent.
        Schema::create('agent_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();                 // PN-2611-0001
            $table->foreignId('agent_id')->constrained();
            $table->string('period', 7);                             // 2026-11
            $table->json('rank');                                    // code, name at the close
            $table->unsignedInteger('terminal_amount');
            $table->unsignedInteger('continuing_amount');
            $table->unsignedInteger('referral_amount');
            $table->unsignedInteger('monthly_fee');                  // tax-inclusive
            $table->integer('net');                                  // rewards − monthly fee
            $table->string('kind', 10);                              // payout, invoice, none
            $table->json('details');                                 // rows at the close (shipments, merchants)
            $table->json('issuer');
            $table->json('bank')->nullable();                        // payout: the agent's account at the close
            $table->date('issued_on');
            $table->date('due_on');                                  // end of the next month
            $table->string('status', 10)->default('unpaid');         // unpaid, paid (payout / invoice), none
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['agent_id', 'period']);
            $table->index(['period', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_settlements');
    }
};
