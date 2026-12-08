<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 代理店情報の変更申請, and the agent's qualified-invoice registration number (shown on payment notices). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('invoice_registration_number', 14)->nullable()->after('address');   // T + 13 digits
        });
        Schema::create('agent_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained();
            $table->foreignId('requested_by')->constrained('agent_users');
            $table->json('fields');                            // field => [current, requested]; the account masked
            $table->text('bank_account')->nullable();          // requested account, encrypted
            $table->string('reason', 500)->nullable();
            $table->string('document_path')->nullable();       // private disk
            $table->string('document_name')->nullable();
            $table->string('document_mime', 100)->nullable();
            $table->string('status', 16)->default('pending');  // pending, approved, rejected, canceled
            $table->string('comment', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('admin_users');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_change_requests');
        Schema::table('agents', fn (Blueprint $table) => $table->dropColumn('invoice_registration_number'));
    }
};
