<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merchant applications from the public form and their review (書類確認 → 審査 → 契約・発行).
 * Uploaded documents are stored on the private disk and only shown in the admin portal.
 * NOT NULL times are DATETIME (see 2026_12_08_000100).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_applications', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 16)->unique();             // R-1001
            $table->string('status', 16)->default('documents');    // documents, incomplete, review, contract, approved, rejected
            $table->string('source', 16)->default('web');          // web
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->string('business_type', 8);
            $table->string('company');
            $table->string('store_name');
            $table->string('industry', 32);
            $table->string('usage', 16);
            $table->string('representative');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('postal_code', 8)->nullable();
            $table->string('address');
            $table->string('website')->nullable();
            $table->string('monthly_volume', 16)->nullable();
            $table->unsignedSmallInteger('terminal_count')->nullable();
            $table->foreignId('terms_version_id')->constrained('terms_versions');
            $table->dateTime('terms_agreed_at');
            $table->string('ip', 45)->nullable();
            $table->string('screening', 16)->nullable();          // ok, more, ng (反社チェック)
            $table->string('industry_check', 16)->nullable();     // ok, ng
            $table->text('review_memo')->nullable();
            $table->string('decision_reason')->nullable();        // shown to the applicant on rejection / document request
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->foreignId('merchant_id')->nullable()->constrained();
            $table->dateTime('submitted_at');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_application_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);                           // identity, registration
            $table->string('path');                               // private disk
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->string('status', 16)->default('pending');     // pending, accepted, returned
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_documents');
        Schema::dropIfExists('merchant_applications');
    }
};
