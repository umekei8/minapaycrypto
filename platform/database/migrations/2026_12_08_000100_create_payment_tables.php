<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments go straight from the customer to the merchant's own wallet (no custody).
 * Each open payment to the same address is told apart by a unique amount tail
 * (BTC / ETH / JPYC), a destination tag (XRP) or a reference key (SOL).
 *
 * NOT NULL times are DATETIME: on the production server (explicit_defaults_for_timestamp
 * off) a NOT NULL TIMESTAMP needs a default and may get ON UPDATE CURRENT_TIMESTAMP.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The first production run stopped after these two tables (empty) were created.
        if (! Schema::hasTable('payments')) {
            Schema::dropIfExists('rate_snapshots');
            Schema::dropIfExists('merchant_wallets');
        }

        Schema::create('merchant_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('currency', 10);
            $table->string('address', 128);
            $table->boolean('tag_required')->default(false);     // XRP exchange wallet with its own fixed tag
            $table->unsignedBigInteger('destination_tag')->nullable(); // that fixed tag
            $table->timestamp('verified_at')->nullable();
            $table->string('status', 16)->default('active');     // active, replaced
            $table->timestamps();
            $table->index(['merchant_id', 'currency', 'status']);
        });

        Schema::create('rate_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 10);
            $table->string('source', 24);                         // coingecko, bitflyer, coinmarketcap, fixed
            $table->decimal('rate_jpy', 30, 10);
            $table->dateTime('fetched_at');
            $table->index(['currency', 'fetched_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();            // pay_…
            $table->foreignId('merchant_id')->constrained();
            $table->string('channel', 16);                        // terminal, link, tag, api, invoice
            $table->unsignedBigInteger('terminal_id')->nullable();
            $table->unsignedInteger('amount_jpy');
            $table->string('fee_payer', 16);                      // merchant, customer
            $table->decimal('fee_rate', 8, 6);                    // tax-exclusive, as in force at creation
            $table->decimal('tax_rate', 6, 4);
            $table->unsignedInteger('fee_jpy')->default(0);       // added to the price when the customer pays it (tax-inclusive)
            $table->unsignedInteger('total_jpy');
            $table->string('currency', 10)->nullable();
            $table->string('network', 16)->nullable();
            $table->decimal('market_rate_jpy', 30, 10)->nullable(); // average of the sources
            $table->decimal('rate_jpy', 30, 10)->nullable();        // applied rate (after the markup)
            $table->timestamp('rate_locked_until')->nullable();
            $table->decimal('crypto_amount', 36, 18)->nullable();   // with the unique tail
            $table->string('pay_to_address', 128)->nullable();
            $table->unsignedBigInteger('destination_tag')->nullable();
            $table->string('sol_reference', 64)->nullable();
            $table->string('mode', 16);                           // speed, normal, security
            $table->unsignedSmallInteger('required_confirmations')->nullable();
            $table->unsignedSmallInteger('current_confirmations')->default(0);
            $table->decimal('received_amount', 36, 18)->default(0);
            $table->string('status', 24);
            $table->string('refund_status', 24)->default('none');
            $table->timestamp('detected_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('last_checked_at')->nullable();     // chain check throttle
            $table->string('description')->nullable();
            $table->string('order_id', 64)->nullable();
            $table->string('customer_email')->nullable();
            $table->string('success_url', 1024)->nullable();
            $table->string('cancel_url', 1024)->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('livemode')->default(true);
            $table->timestamps();
            $table->index(['merchant_id', 'created_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['pay_to_address', 'currency', 'status']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->string('tx_hash', 128);
            $table->decimal('amount', 36, 18);
            $table->string('from_address', 128)->nullable();
            $table->unsignedBigInteger('block_height')->nullable();
            $table->unsignedInteger('confirmations')->default(0);
            $table->dateTime('detected_at');
            $table->string('status', 16)->default('pending');   // pending, confirmed, dropped
            $table->timestamps();
            $table->unique(['payment_id', 'tx_hash']);
        });

        Schema::create('payment_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->string('from', 24)->nullable();
            $table->string('to', 24);
            $table->string('source', 16);                         // chain, cron, api, terminal, admin, checkout
            $table->dateTime('at');
        });
    }

    public function down(): void
    {
        foreach (['payment_status_logs', 'payment_transactions', 'payments', 'rate_snapshots', 'merchant_wallets'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
