<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 代理店申込 (public form) → 代理店審査 (one-step approval that creates the agent).
        Schema::create('agent_applications', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 16)->unique();            // AR-1001
            $table->string('status', 16)->default('review');      // review, approved, rejected
            $table->foreignId('referrer_agent_id')->nullable()->constrained('agents');
            $table->foreignId('agent_rank_id')->constrained();     // the rank applied for
            $table->string('business_type', 8);
            $table->string('company');
            $table->string('representative');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('postal_code', 8)->nullable();
            $table->string('address');
            $table->json('documents');                            // [{kind, path, name, mime, size}] on the private disk
            $table->foreignId('terms_version_id')->constrained('terms_versions');
            $table->dateTime('terms_agreed_at');
            $table->string('ip', 45)->nullable();
            $table->text('review_memo')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->dateTime('submitted_at');
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_applications');
    }
};
