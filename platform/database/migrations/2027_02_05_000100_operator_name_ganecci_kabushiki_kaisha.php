<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The official company name is 「GANECCI株式会社」 (owner, 2026-12-23), as in the terms. This undoes the
 * 2027_01_28 change: the invoice issuer is changed only while it still holds that value, so an issuer
 * edited in the admin screen is left alone. Invoices already issued keep the name printed on them.
 */
return new class extends Migration
{
    private const OLD = '株式会社GANECCI';

    private const NEW = 'GANECCI株式会社';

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
