<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a join fee invoice was voided, so 代理店精算 can show the cancellation on its own date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_join_fees', function (Blueprint $table) {
            $table->dateTime('voided_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('agent_join_fees', function (Blueprint $table) {
            $table->dropColumn('voided_at');
        });
    }
};
