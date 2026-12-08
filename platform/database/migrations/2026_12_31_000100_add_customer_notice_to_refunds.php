<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refund notice to the customer (once, when the refund is recorded as done).
        Schema::table('refunds', function (Blueprint $table) {
            $table->boolean('notify_customer')->default(false)->after('memo');
            $table->timestamp('customer_notified_at')->nullable()->after('notify_customer');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropColumn(['notify_customer', 'customer_notified_at']);
        });
    }
};
