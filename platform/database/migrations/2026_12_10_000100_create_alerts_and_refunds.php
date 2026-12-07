<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NOT NULL times are DATETIME (see 2026_12_08_000100). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);                           // delay, underpaid, overpaid, late_payment, monitor_error
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->foreignId('merchant_id')->nullable()->constrained();
            $table->string('currency', 10)->nullable();
            $table->string('message');
            $table->string('status', 16)->default('open');      // open, resolved
            $table->dateTime('raised_at');
            $table->dateTime('notified_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable(); // admin user; null = automatic
            $table->string('resolution')->nullable();
            $table->timestamps();
            $table->index(['status', 'raised_at']);
            $table->index(['merchant_id', 'status']);
            $table->index(['payment_id', 'type']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 16)->unique();           // RF-0001
            $table->foreignId('payment_id')->constrained();
            $table->foreignId('merchant_id')->constrained();
            $table->string('scope', 8);                           // full, partial
            $table->unsignedInteger('amount_jpy');                // for the books
            $table->string('reason', 24);
            $table->string('method', 16);                         // crypto_same, crypto_other, cash, bank, other
            $table->string('currency', 10)->nullable();
            $table->decimal('crypto_amount', 36, 18)->nullable();
            $table->string('to_address', 128)->nullable();
            $table->string('tx_hash', 128)->nullable();
            $table->string('status', 16);                         // pending, done, canceled
            $table->text('memo')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->unsignedBigInteger('created_by');             // merchant user
            $table->timestamps();
            $table->index(['merchant_id', 'created_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dateTime('late_check_until')->nullable()->after('last_checked_at');   // expired payments stay watched until then
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('late_check_until'));
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_alerts');
    }
};
