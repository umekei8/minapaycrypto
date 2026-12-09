<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Merchant notification settings (mockup m-settings 通知): where payment mails go, and which ones.
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('notify_email')->nullable();                     // null = the merchant's e-mail
            $table->string('notify_level', 16)->default('confirmed');       // all, confirmed, alerts
        });
    }

    public function down(): void
    {
        Schema::table('merchants', fn (Blueprint $t) => $t->dropColumn(['notify_email', 'notify_level']));
    }
};
