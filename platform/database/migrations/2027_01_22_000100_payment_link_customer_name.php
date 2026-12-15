<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Addressee of a payment link e-mail (宛名): "山田 太郎 様" instead of "お客様". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_links', function (Blueprint $table) {
            $table->string('customer_name', 100)->nullable()->after('customer_email');
            $table->string('honorific', 4)->nullable()->after('customer_name');   // 様, 御中
        });
    }

    public function down(): void
    {
        Schema::table('payment_links', fn (Blueprint $t) => $t->dropColumn(['customer_name', 'honorific']));
    }
};
