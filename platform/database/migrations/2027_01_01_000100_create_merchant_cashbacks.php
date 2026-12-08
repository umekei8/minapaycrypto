<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // キャッシュバック: one statement per merchant and month, frozen when the operator confirms the month.
        Schema::create('merchant_cashbacks', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();                 // CB-2612-0001
            $table->foreignId('merchant_id')->constrained();
            $table->string('period', 7);                            // 2026-12
            $table->unsignedInteger('payment_count');
            $table->unsignedBigInteger('base_jpy');                 // completed payments at their own rates
            $table->unsignedInteger('amount_jpy');                  // this month's cashback
            $table->unsignedInteger('carried_in_jpy')->default(0);  // carried over from the previous statement
            $table->unsignedInteger('total_jpy');                   // amount + carried in
            $table->string('status', 12);                           // unpaid (to transfer) / carried (under the minimum) / paid / none
            $table->json('details');                                // per-payment rows at confirmation
            $table->text('bank')->nullable();                       // encrypted: the account at confirmation
            $table->date('due_on');
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'period']);
            $table->index(['period', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_cashbacks');
    }
};
