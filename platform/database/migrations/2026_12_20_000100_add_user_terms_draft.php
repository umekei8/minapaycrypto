<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registers the draft customer terms (pending legal review), linked from the payment pages.
 * Skipped when customer terms already exist; a reviewed version is added from the admin screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('terms_versions')->where('kind', 'user')->exists()) {
            return;
        }
        DB::table('terms_versions')->insert([
            'kind' => 'user', 'version' => '第0.9版（案）',
            'body' => trim(file_get_contents(database_path('data/terms/user-0.9.txt'))),
            'effective_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('terms_versions')->where('kind', 'user')->where('version', '第0.9版（案）')->delete();
    }
};
