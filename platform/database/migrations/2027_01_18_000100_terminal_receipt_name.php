<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terminals', function (Blueprint $table) {
            // Store name printed on this terminal's receipts and shown on its customer display;
            // empty = the merchant's store name.
            $table->string('receipt_name', 64)->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('terminals', fn (Blueprint $t) => $t->dropColumn('receipt_name'));
    }
};
