<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();              // A-001
            $table->foreignId('agent_rank_id')->constrained();
            $table->foreignId('referrer_agent_id')->nullable()->constrained('agents');
            $table->string('business_type', 8);                // corp, sole
            $table->string('company');
            $table->string('representative');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('postal_code', 8)->nullable();
            $table->string('address')->nullable();
            $table->text('bank_account')->nullable();          // for reward payouts; encrypted JSON (not a json column: MariaDB checks json_valid)
            $table->string('status', 16)->default('active');   // active, suspended
            $table->timestamps();
        });

        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();              // M-0001
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->string('business_type', 8);
            $table->string('company');
            $table->string('store_name');
            $table->string('industry', 32);
            $table->string('usage', 16);                       // terminal, online, both
            $table->string('representative');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('postal_code', 8)->nullable();
            $table->string('address')->nullable();
            $table->string('website')->nullable();
            $table->text('bank_account')->nullable();          // for cashback payouts; encrypted JSON (see agents.bank_account)
            $table->string('payment_mode', 16)->default('normal'); // speed, normal, security
            $table->string('fee_payer', 16)->default('merchant');  // merchant, customer
            $table->json('enabled_currencies');
            $table->string('status', 16)->default('active');   // active, suspended
            $table->string('suspend_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchants');
        Schema::dropIfExists('agents');
    }
};
