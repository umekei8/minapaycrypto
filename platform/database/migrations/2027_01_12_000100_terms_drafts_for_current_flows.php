<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Draft terms matching the current flows (pending legal review; edited from the admin screen):
 * agent terms 第0.9版（案）, and 第0.91版（案） of the merchant / user terms. A merchant / user version is added only
 * while the current one is still the seeded draft, so terms already edited in the admin screen are left alone.
 */
return new class extends Migration
{
    private const NEW = [
        'agent' => ['第0.9版（案）', 'agent-0.9.txt', null],
        'merchant' => ['第0.91版（案）', 'merchant-0.91.txt', 'merchant-0.9.txt'],
        'user' => ['第0.91版（案）', 'user-0.91.txt', 'user-0.9.txt'],
    ];

    public function up(): void
    {
        $text = fn (string $file) => trim(file_get_contents(database_path('data/terms/'.$file)));
        foreach (self::NEW as $kind => [$version, $file, $seeded]) {
            $current = DB::table('terms_versions')->where('kind', $kind)->where('effective_at', '<=', now())
                ->orderByDesc('effective_at')->orderByDesc('id')->first();
            $replaceable = $seeded === null ? $current === null : ($current === null || trim($current->body) === $text($seeded));
            if (! $replaceable || DB::table('terms_versions')->where('kind', $kind)->where('version', $version)->exists()) {
                continue;
            }
            DB::table('terms_versions')->insert(['kind' => $kind, 'version' => $version, 'body' => $text($file),
                'effective_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::NEW as $kind => [$version]) {
            DB::table('terms_versions')->where('kind', $kind)->where('version', $version)->delete();
        }
    }
};
