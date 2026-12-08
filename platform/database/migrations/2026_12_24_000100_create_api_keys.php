<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Merchant API: secret keys (stored as hashes), the request log and idempotency records.
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('prefix', 16);                        // sk_live_
            $table->string('key_hash', 64)->unique();            // sha256 of the whole key
            $table->string('last4', 4);
            $table->unsignedBigInteger('created_by')->nullable(); // merchant_users.id
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();         // set when rotated: the old key keeps working until then
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('api_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->unsignedBigInteger('api_key_id')->nullable();
            $table->string('request_id', 32)->unique();
            $table->string('method', 8);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status');
            $table->string('error_code', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at');
            $table->index(['merchant_id', 'id']);
        });
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('idem_key', 255);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status');
            $table->longText('response');
            $table->dateTime('created_at');
            $table->unique(['merchant_id', 'idem_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
        Schema::dropIfExists('api_requests');
        Schema::dropIfExists('api_keys');
    }
};
