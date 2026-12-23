<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a merchant user closed the setup checklist on the dashboard (はじめにやること). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_users', function (Blueprint $table) {
            $table->dateTime('setup_hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchant_users', function (Blueprint $table) {
            $table->dropColumn('setup_hidden_at');
        });
    }
};
