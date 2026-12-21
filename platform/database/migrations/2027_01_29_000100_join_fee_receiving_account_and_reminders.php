<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The receiving bank account given by the owner (2026-12-21) becomes the invoice issuer's 振込先 when none
 * is registered yet (one entered on the admin screen is kept; staging's fictitious one is replaced). Join fee invoices get reminders like fee invoices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_join_fees', function (Blueprint $table) {
            $table->json('reminders')->nullable()->after('mailed_at');
        });

        $row = DB::table('settings')->where('key', 'invoice_issuer')->first();
        $value = $row ? json_decode((string) $row->value, true) : null;   // a fresh install gets it from MasterSeeder
        // Empty, or the fictitious account mp:demo-data put on staging: replaced. Anything else was entered by the owner.
        if (! is_array($value) || ! in_array(trim((string) ($value['bank'] ?? '')), ['', '検証銀行 本店 普通 0000000 ﾐﾅﾍﾟｲ'], true)) {
            return;
        }
        $value['bank'] = config('operator.receiving_account.text');
        DB::table('settings')->where('key', 'invoice_issuer')->update(['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
    }

    public function down(): void
    {
        Schema::table('agent_join_fees', function (Blueprint $table) {
            $table->dropColumn('reminders');
        });
    }
};
