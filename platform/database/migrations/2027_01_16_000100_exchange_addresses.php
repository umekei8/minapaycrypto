<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Known exchange deposit addresses, kept by the operator, to warn (not block) when a merchant registers one as
 * its receiving wallet. merchant_wallets.checks keeps the automatic check results shown at registration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 10)->nullable();          // null: any currency on that address format
            $table->string('address', 128);
            $table->string('address_key', 128)->index();        // normalized for matching (0x… lower-cased)
            $table->string('exchange', 80);
            $table->string('memo', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['address_key', 'currency']);
        });
        Schema::table('merchant_wallets', function (Blueprint $table) {
            $table->json('checks')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_wallets', fn (Blueprint $table) => $table->dropColumn('checks'));
        Schema::dropIfExists('exchange_addresses');
    }
};
