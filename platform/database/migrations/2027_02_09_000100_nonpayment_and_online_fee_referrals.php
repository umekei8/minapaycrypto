<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-30:
 *  - Unpaid platform fees: the service is suspended once a fee invoice is unpaid 2 months after its due date, and
 *    the contract is terminated after 3 months (Services\Billing\Nonpayment). merchants.status gains 'terminated';
 *    nonpayment_suspended_at marks a suspension made by that rule (lifted automatically once paid);
 *    terminated_at is when the contract ended.
 *  - Online-only plan fees count for the referring agent's referral reward (checklist 037): the reward is fixed when
 *    the initial fee or a fee invoice with the online monthly fee is paid (Services\Agents\OnlineFeeReferrals), and
 *    stamped with the settlement that pays it, like agent join fees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->dateTime('nonpayment_suspended_at')->nullable();
            $table->dateTime('terminated_at')->nullable();
        });
        foreach (['fee_invoices', 'merchant_initial_fees'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('referral_agent_id')->nullable()->constrained('agents')->nullOnDelete();
                $table->unsignedInteger('referral_base')->nullable();          // tax-inclusive yen the reward is computed on
                $table->decimal('referral_rate', 8, 6)->nullable();
                $table->unsignedInteger('referral_amount')->nullable();
                $table->foreignId('agent_settlement_id')->nullable()->constrained('agent_settlements')->nullOnDelete();
                $table->index(['referral_agent_id', 'paid_on']);
            });
        }
    }

    public function down(): void
    {
        foreach (['fee_invoices', 'merchant_initial_fees'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['referral_agent_id', 'paid_on']);
                $table->dropConstrainedForeignId('agent_settlement_id');
                $table->dropConstrainedForeignId('referral_agent_id');
                $table->dropColumn(['referral_base', 'referral_rate', 'referral_amount']);
            });
        }
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn(['nonpayment_suspended_at', 'terminated_at']);
        });
    }
};
