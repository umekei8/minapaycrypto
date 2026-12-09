<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Payment reminders sent for a fee invoice: {"due_soon": "...", "overdue": "...", "final": "..."} (ISO times).
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->json('reminders')->nullable()->after('mailed_at');
        });
    }

    public function down(): void
    {
        Schema::table('fee_invoices', fn (Blueprint $t) => $t->dropColumn('reminders'));
    }
};
