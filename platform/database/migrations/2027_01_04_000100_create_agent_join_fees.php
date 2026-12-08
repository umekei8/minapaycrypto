<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 代理店加盟金: an invoice per agent (tax-inclusive, as the rank terms are); when it is paid the referrer earns
        // the referral reward (join fee × the referrer's rank rate on the payment date, truncated), counted in that month.
        Schema::create('agent_join_fees', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();               // JF-0001
            $table->foreignId('agent_id')->constrained();
            $table->json('rank');                                 // code, name when issued
            $table->unsignedInteger('amount_jpy');                // tax-inclusive
            $table->decimal('tax_rate', 6, 4);
            $table->unsignedInteger('tax_jpy');                   // included tax
            $table->json('issuer');
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 10)->default('unpaid');      // unpaid, paid, void
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->foreignId('referrer_agent_id')->nullable()->constrained('agents');
            $table->decimal('referral_rate', 8, 6)->nullable();   // fixed when paid
            $table->unsignedInteger('referral_amount')->nullable();
            $table->timestamp('mailed_at')->nullable();
            $table->timestamps();
            $table->index(['referrer_agent_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_join_fees');
    }
};
