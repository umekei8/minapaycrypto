<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfers into a merchant's receiving address that no payment claimed (wrong amount, missing
 * tag / reference, a second transfer …). They are kept so that money never goes unseen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unmatched_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('currency', 8);
            $table->string('address', 128);
            $table->string('tx_hash', 128);
            $table->decimal('amount', 36, 18);
            $table->string('from_address', 128)->nullable();
            $table->dateTime('occurred_at');
            $table->string('status', 16)->default('open');   // open, matched (a payment claimed it), assigned, dismissed
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->string('note', 255)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['currency', 'tx_hash']);
            $table->index(['status', 'merchant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unmatched_transfers');
    }
};
