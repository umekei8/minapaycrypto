<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every e-mail handed to the mail server: recipient, subject, kind and the server's answer.
        // No body (mails carry no addresses or bank details anyway). Kept for 90 days.
        Schema::create('mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mailable', 120)->nullable();
            $table->string('to', 254);
            $table->string('subject', 255);
            $table->string('status', 10);   // sending | sent | failed
            $table->string('message_id', 255)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->timestamp('sent_at')->nullable();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
    }
};
