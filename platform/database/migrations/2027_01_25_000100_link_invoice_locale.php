<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Language of the e-mail a payment link or an invoice sends to the customer (ja / en). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_links', 'merchant_invoices'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->string('locale', 5)->default('ja')->after('customer_email'));
        }
    }

    public function down(): void
    {
        foreach (['payment_links', 'merchant_invoices'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('locale'));
        }
    }
};
