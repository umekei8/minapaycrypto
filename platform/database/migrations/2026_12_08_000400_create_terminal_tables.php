<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** POS terminals (Android app) and their credentials. Secrets are stored as SHA-256 only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->id();
            $table->string('serial', 64)->unique();
            $table->string('device_no', 16)->unique();            // T-00001
            $table->foreignId('owner_agent_id')->nullable()->constrained('agents');
            $table->foreignId('merchant_id')->nullable()->constrained();
            $table->string('status', 16)->default('stock');       // stock, shipped, active, retired
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('last_heartbeat_at')->nullable();
            $table->string('app_version', 32)->nullable();
            $table->json('last_status')->nullable();               // printer, battery, … as reported
            $table->timestamps();
        });

        Schema::create('terminal_activation_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('key_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->foreignId('used_terminal_id')->nullable()->constrained('terminals');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('terminal_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terminal_id')->constrained();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', fn (Blueprint $t) => $t->index(['terminal_id', 'id']));
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropIndex(['terminal_id', 'id']));
        foreach (['terminal_tokens', 'terminal_activation_keys', 'terminals'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
