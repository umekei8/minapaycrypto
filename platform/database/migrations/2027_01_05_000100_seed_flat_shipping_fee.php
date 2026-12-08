<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nationwide flat shipping of ¥2,200 tax-inclusive (¥2,000 + 10%) per delivery, when none is set yet (owner, 2026-12). */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('product_prices')->where('item', 'shipping')->exists()) {
            DB::table('product_prices')->insert(['item' => 'shipping', 'effective_from' => '2026-12-01', 'amount_excl_tax' => 2000, 'tax_rate' => '0.1000',
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
