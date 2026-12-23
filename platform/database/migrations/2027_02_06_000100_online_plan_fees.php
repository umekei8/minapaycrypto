<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * オンラインのみ plan fees (owner, 2026-12-23): an initial fee invoiced on approval (live payments start once it is
 * paid) and a monthly fee on the monthly platform-fee invoice. See App\Services\Merchants\OnlineFees.
 *
 * - merchants.online_fees_from / online_fees_until: the months the online-only monthly fee is charged for (null from =
 *   no online fees; existing merchants keep null until the operator decides). online_initial_fee_pending: live
 *   payments wait for the initial fee.
 * - fee_invoices.online_monthly_jpy: the monthly fee line (tax-exclusive), taxed with the payment fees on the subtotal.
 * - merchant_initial_fees: the initial fee invoices (OF-0001…), like agent_join_fees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->date('online_fees_from')->nullable();
            $table->date('online_fees_until')->nullable();
            $table->boolean('online_initial_fee_pending')->default(false);
        });
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->unsignedInteger('online_monthly_jpy')->default(0);
        });
        Schema::create('merchant_initial_fees', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();               // OF-0001
            $table->foreignId('merchant_id')->constrained();
            $table->unsignedInteger('amount_jpy');                // tax-inclusive
            $table->decimal('tax_rate', 6, 4);
            $table->unsignedInteger('tax_jpy');                   // included tax
            $table->json('issuer');
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 10)->default('unpaid');      // unpaid, paid, void
            $table->dateTime('voided_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->timestamp('mailed_at')->nullable();
            $table->json('reminders')->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_initial_fees');
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->dropColumn('online_monthly_jpy');
        });
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn(['online_fees_from', 'online_fees_until', 'online_initial_fee_pending']);
        });
    }
};
