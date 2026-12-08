<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // API / webhook id of merchant invoices (inv_…); the number (MP-INV-0001) is per merchant only.
        Schema::table('merchant_invoices', function (Blueprint $table) {
            $table->string('public_id', 32)->nullable()->unique()->after('id');
        });
        foreach (DB::table('merchant_invoices')->whereNull('public_id')->pluck('id') as $id) {
            DB::table('merchant_invoices')->where('id', $id)->update(['public_id' => 'inv_'.Str::random(20)]);
        }
    }

    public function down(): void
    {
        Schema::table('merchant_invoices', fn (Blueprint $t) => $t->dropColumn('public_id'));
    }
};
