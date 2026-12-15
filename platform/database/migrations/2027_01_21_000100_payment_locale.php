<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The language the customer used on the payment page (ja / en): the receipt and refund mails use it. */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->after('customer_email');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
