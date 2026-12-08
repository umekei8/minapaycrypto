<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 入金消込: imported bank statements (incoming rows only) and their match to invoices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file_name', 200);
            $table->char('sha256', 64)->unique();
            $table->json('account');                       // bank/branch codes and names, last 4 digits only
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('deposit_count');
            $table->unsignedBigInteger('deposit_total');
            $table->unsignedInteger('new_count');          // rows not seen in earlier imports
            $table->unsignedInteger('matched_count');      // reconciled automatically
            $table->foreignId('imported_by')->constrained('admin_users');
            $table->timestamps();
        });

        Schema::create('bank_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_import_id')->constrained();
            $table->char('fingerprint', 64)->unique();     // same row in an overlapping statement is skipped
            $table->string('ref', 16);
            $table->date('booked_on');
            $table->date('value_on')->nullable();
            $table->string('txn_type', 4);
            $table->unsignedBigInteger('amount');
            $table->string('payer_name', 100);
            $table->string('payer_bank', 40)->nullable();
            $table->string('payer_branch', 40)->nullable();
            $table->string('summary', 40)->nullable();
            $table->string('edi', 40)->nullable();
            $table->string('status', 16);                  // matched, review, unmatched, ignored
            $table->string('reason', 255)->nullable();     // why it needs review, or why ignored
            $table->string('target_type', 32)->nullable(); // matched document (or the suggestion while in review)
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('matched_by', 16)->nullable();  // auto, admin
            $table->foreignId('decided_by')->nullable()->constrained('admin_users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'booked_on']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_deposits');
        Schema::dropIfExists('bank_imports');
    }
};
