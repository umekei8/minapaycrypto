<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terminals', function (Blueprint $table) {
            $table->string('location', 64)->nullable()->after('merchant_id');   // set by the merchant, e.g. "レジ1"
            $table->string('stop_reason')->nullable()->after('status');
        });
        Schema::table('terminal_activation_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('issued_by')->nullable()->after('merchant_id');   // merchant user
        });
    }

    public function down(): void
    {
        Schema::table('terminals', fn (Blueprint $t) => $t->dropColumn(['location', 'stop_reason']));
        Schema::table('terminal_activation_keys', fn (Blueprint $t) => $t->dropColumn('issued_by'));
    }
};
