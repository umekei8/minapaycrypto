<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registers the draft merchant terms (pending legal review) so the application form opens.
 * Skipped when merchant terms already exist; a reviewed version is added from the admin screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('terms_versions')->where('kind', 'merchant')->exists()) {
            return;
        }
        DB::table('terms_versions')->insert([
            'kind' => 'merchant', 'version' => '第0.9版（案）',
            'body' => trim(file_get_contents(database_path('data/terms/merchant-0.9.txt'))),
            'effective_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('terms_versions')->where('kind', 'merchant')->where('version', '第0.9版（案）')->delete();
    }
};
