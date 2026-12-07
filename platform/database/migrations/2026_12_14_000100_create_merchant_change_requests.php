<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->foreignId('requested_by')->constrained('merchant_users');
            $table->json('fields');                           // field => [current, requested] ("changes" clashes with Eloquent)
            $table->string('reason', 500)->nullable();
            $table->string('document_path')->nullable();      // private disk
            $table->string('document_name')->nullable();
            $table->string('document_mime', 100)->nullable();
            $table->string('status', 16)->default('pending');  // pending, approved, rejected, canceled
            $table->string('comment', 500)->nullable();        // operator's comment, mailed on rejection
            $table->foreignId('decided_by')->nullable()->constrained('admin_users');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_change_requests');
    }
};
