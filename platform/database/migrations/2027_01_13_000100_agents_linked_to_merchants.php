<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An agent is also a merchant: the agent application creates a merchant application (merchant review),
        // and the agent's features are reached from the merchant portal.
        Schema::table('agents', function (Blueprint $table) {
            $table->foreignId('merchant_id')->nullable()->unique()->after('id')->constrained();
        });
        Schema::table('agent_applications', function (Blueprint $table) {
            $table->foreignId('merchant_application_id')->nullable()->after('source')->constrained();
            $table->foreignId('merchant_id')->nullable()->after('merchant_application_id')->constrained(); // the applicant's merchant (existing, or issued by the merchant review)
        });
    }

    public function down(): void
    {
        Schema::table('agent_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchant_application_id');
            $table->dropConstrainedForeignId('merchant_id');
        });
        Schema::table('agents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchant_id');
        });
    }
};
