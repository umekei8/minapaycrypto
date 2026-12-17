<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A voided fee invoice can be reissued for the same month: the one-invoice-per-month key becomes a plain
 * index (one non-void invoice per merchant and month is checked when issuing), and the new invoice points
 * to the one it replaces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_invoices', function (Blueprint $t) {
            $t->index(['merchant_id', 'period']);
        });
        Schema::table('fee_invoices', function (Blueprint $t) {
            $t->dropUnique(['merchant_id', 'period']);
            $t->foreignId('reissued_from_id')->nullable()->after('month_close_id')->constrained('fee_invoices');
        });
    }

    public function down(): void
    {
        Schema::table('fee_invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reissued_from_id');
            $t->unique(['merchant_id', 'period']);
        });
        Schema::table('fee_invoices', function (Blueprint $t) {
            $t->dropIndex(['merchant_id', 'period']);
        });
    }
};
