<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master data. Rates and prices are effective-dated so past calculations never change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();            // BTC, ETH, SOL, XRP, JPYC
            $table->string('name');
            $table->string('network', 32);                     // bitcoin, ethereum, solana, xrpl
            $table->unsignedTinyInteger('decimals');           // display / quantization precision
            $table->string('contract_address')->nullable();    // ERC-20 tokens (JPYC)
            $table->json('confirmations');                     // {"speed":0,"normal":1,"security":6}
            $table->unsignedSmallInteger('delay_alert_minutes');
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('fee_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('rate', 8, 6);                     // tax-exclusive, e.g. 0.010000 = 1%
            $table->date('effective_from')->unique();
            $table->timestamps();
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('rate', 6, 4);                     // 0.1000 = 10%
            $table->date('effective_from')->unique();
            $table->timestamps();
        });

        Schema::create('agent_ranks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 4)->unique();               // L1..L5
            $table->string('name');
            $table->unsignedTinyInteger('sort');
            $table->timestamps();
        });

        Schema::create('agent_rank_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_rank_id')->constrained();
            $table->unsignedBigInteger('join_fee');            // yen, tax-exclusive
            $table->unsignedBigInteger('monthly_fee');
            $table->unsignedBigInteger('terminal_reward');
            $table->decimal('continuing_rate', 8, 6);
            $table->decimal('referral_rate', 8, 6);
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['agent_rank_id', 'effective_from']);
        });

        Schema::create('cashback_tiers', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('nth');                // n-th payment in the month; the last tier applies to all later ones
            $table->decimal('rate', 8, 6);
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['nth', 'effective_from']);
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->string('item', 32);                        // merchant_price, agent_wholesale, unit_cost, shipping
            $table->unsignedBigInteger('amount_excl_tax');
            $table->decimal('tax_rate', 6, 4);
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['item', 'effective_from']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('terms_versions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);                        // merchant, agent, user
            $table->string('version', 16);
            $table->longText('body');
            $table->dateTime('effective_at');
            $table->timestamps();
            $table->unique(['kind', 'version']);
        });

        Schema::create('manual_pages', function (Blueprint $table) {
            $table->id();
            $table->string('portal', 16);                      // admin, merchant, agent
            $table->string('section');
            $table->string('title');
            $table->longText('body_md');
            $table->string('route_name')->nullable();          // "open this screen" link
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['portal', 'sort']);
        });
    }

    public function down(): void
    {
        foreach (['manual_pages', 'terms_versions', 'settings', 'product_prices', 'cashback_tiers', 'agent_rank_terms', 'agent_ranks', 'tax_rates', 'fee_rates', 'currencies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
