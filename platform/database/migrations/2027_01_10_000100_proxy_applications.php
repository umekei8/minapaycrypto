<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Proxy registrations by an admin now go through the same review as web applications.
        // proxy_settings: what only the admin form asks for (fee payer, currencies, payout account...), encrypted JSON.
        Schema::table('merchant_applications', function (Blueprint $table) {
            $table->text('proxy_settings')->nullable()->after('terminal_count');
            $table->unsignedBigInteger('created_by')->nullable()->after('proxy_settings'); // admin_users.id for source = proxy
        });
        Schema::table('agent_applications', function (Blueprint $table) {
            $table->string('source', 16)->default('web')->after('status');                  // web, proxy
            $table->text('proxy_settings')->nullable()->after('documents');
            $table->unsignedBigInteger('created_by')->nullable()->after('proxy_settings');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', fn (Blueprint $t) => $t->dropColumn(['proxy_settings', 'created_by']));
        Schema::table('agent_applications', fn (Blueprint $t) => $t->dropColumn(['source', 'proxy_settings', 'created_by']));
    }
};
