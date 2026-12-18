<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The registered company name is 「株式会社GANECCI」 (owner, 2026-12-18). The invoice issuer was seeded with the
 * earlier form; it is changed only while it still holds that seeded value, so an issuer edited in the admin
 * screen is left alone. Terms texts are legal documents and are not rewritten here.
 */
return new class extends Migration
{
    private const OLD = 'GANECCI株式会社';

    private const NEW = '株式会社GANECCI';

    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        $row = DB::table('settings')->where('key', 'invoice_issuer')->first();
        if (! $row) {
            return;
        }
        $value = json_decode((string) $row->value, true);
        if (! is_array($value) || ($value['company'] ?? null) !== $from) {
            return;
        }
        $value['company'] = $to;
        DB::table('settings')->where('key', 'invoice_issuer')->update(['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
    }
};
