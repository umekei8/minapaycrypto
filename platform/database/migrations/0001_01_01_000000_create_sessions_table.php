<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // One token table per portal: the same e-mail may exist in more than one user table.
        // Invitations (first password) use their own tables, so a reset token can never pass as one.
        foreach (['admin', 'merchant', 'agent'] as $portal) {
            foreach (['password_reset_tokens', 'invitation_tokens'] as $kind) {
                Schema::create("{$portal}_{$kind}", function (Blueprint $table) {
                    $table->string('email')->primary();
                    $table->string('token');
                    $table->timestamp('created_at')->nullable();
                });
            }
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index(); // id within the guard's own user table
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['admin', 'merchant', 'agent'] as $portal) {
            Schema::dropIfExists("{$portal}_password_reset_tokens");
            Schema::dropIfExists("{$portal}_invitation_tokens");
        }
        Schema::dropIfExists('sessions');
    }
};
