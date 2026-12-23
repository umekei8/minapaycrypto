<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a rank takes new agents. L1 is for existing agents only (agent terms: 「L1は既存代理店のみとし、
 * 新規募集を行わない」): it is no longer offered on the application forms nor given on approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_ranks', function (Blueprint $table) {
            $table->boolean('accepts_applications')->default(true)->after('sort');
        });
        DB::table('agent_ranks')->where('code', 'L1')->update(['accepts_applications' => false]);
    }

    public function down(): void
    {
        Schema::table('agent_ranks', function (Blueprint $table) {
            $table->dropColumn('accepts_applications');
        });
    }
};
