<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The monitor looks transactions up by hash to never count one transfer for two payments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', fn (Blueprint $t) => $t->index('tx_hash'));
    }

    public function down(): void
    {
        Schema::table('payment_transactions', fn (Blueprint $t) => $t->dropIndex(['tx_hash']));
    }
};
