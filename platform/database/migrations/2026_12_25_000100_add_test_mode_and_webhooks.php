<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Test mode: sk_test_ keys make payments with livemode = false (kept apart from real data).
        Schema::table('api_keys', function (Blueprint $table) {
            $table->boolean('livemode')->default(true)->after('merchant_id');
        });
        Schema::table('api_requests', function (Blueprint $table) {
            $table->boolean('livemode')->default(true)->after('api_key_id');
        });

        // Webhooks: where to send, what happened (events, 30 days) and each delivery with its retries.
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();          // we_…
            $table->foreignId('merchant_id')->constrained();
            $table->boolean('livemode');
            $table->string('url', 2000);
            $table->string('description', 100)->nullable();
            $table->json('enabled_events')->nullable();           // null = every event
            $table->text('secret');                               // encrypted (needed to sign)
            $table->text('old_secret')->nullable();               // encrypted; also signs until old_secret_expires_at
            $table->dateTime('old_secret_expires_at')->nullable();
            $table->dateTime('failing_since')->nullable();
            $table->dateTime('disabled_at')->nullable();
            $table->string('disabled_reason', 16)->nullable();    // manual / failing
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();          // evt_…
            $table->foreignId('merchant_id')->constrained();
            $table->boolean('livemode');
            $table->string('type', 64);
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->longText('payload');                          // the exact JSON body sent
            $table->dateTime('created_at');
            $table->index(['merchant_id', 'livemode', 'id']);
        });
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16);                         // pending / succeeded / failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('error', 32)->nullable();              // timeout / connection / http_status / dns / blocked_address
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
            $table->index(['webhook_endpoint_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('events');
        Schema::dropIfExists('webhook_endpoints');
        Schema::table('api_requests', fn (Blueprint $t) => $t->dropColumn('livemode'));
        Schema::table('api_keys', fn (Blueprint $t) => $t->dropColumn('livemode'));
    }
};
