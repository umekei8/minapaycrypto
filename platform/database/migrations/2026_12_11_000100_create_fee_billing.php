<?php

use App\Models\Payment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform fee billing: each completed payment records its fee in crypto (tax-exclusive);
 * the month-end rates are confirmed once per month and turn those fees into yen invoices.
 * NOT NULL times are DATETIME (see 2026_12_08_000100).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('fee_crypto', 36, 18)->nullable()->after('fee_jpy');   // tax-exclusive, set on completion
        });

        Schema::create('month_closes', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7)->unique();                  // 2026-11
            $table->string('status', 16)->default('draft');       // draft, confirmed
            $table->json('rates');                                // {BTC: {rate, sources: {coingecko: …}}, …}
            $table->dateTime('rates_fetched_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();               // INV-2611-0001
            $table->foreignId('merchant_id')->constrained();
            $table->foreignId('month_close_id')->constrained();
            $table->char('period', 7);
            $table->json('lines');                                // per currency: qty, fee, rate, yen, count
            $table->json('issuer');                               // issuer details as printed
            $table->unsignedInteger('subtotal_jpy');
            $table->decimal('tax_rate', 6, 4);
            $table->unsignedInteger('tax_jpy');
            $table->unsignedInteger('total_jpy');
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 16)->default('unpaid');      // unpaid, paid, void
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->dateTime('mailed_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'period']);
            $table->index(['status', 'due_on']);
        });

        // Completed payments made before this change: record their fee now.
        DB::table('payments')->whereIn('status', ['confirmed', 'overpaid'])->whereNull('fee_crypto')->orderBy('id')
            ->each(function ($p) {
                DB::table('payments')->where('id', $p->id)
                    ->update(['fee_crypto' => Payment::feeFor((string) $p->received_amount, (string) $p->fee_rate, (int) $p->amount_jpy, (int) $p->total_jpy)]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('month_closes');
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('fee_crypto'));
    }
};
