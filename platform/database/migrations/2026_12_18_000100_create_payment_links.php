<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // メールリンク決済: a fixed-price payment page sent to (or shared with) a customer.
        Schema::create('payment_links', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();                 // L-0001, shown to the merchant
            $table->string('token', 32)->unique();                  // random part of the public URL
            $table->foreignId('merchant_id')->constrained();
            $table->string('title', 100);
            $table->unsignedInteger('amount_jpy');
            $table->string('customer_email')->nullable();
            $table->text('message')->nullable();
            $table->boolean('reusable')->default(false);             // false: one completed payment only
            $table->dateTime('expires_at');                      // NOT NULL: DATETIME (see create_payment_tables)
            $table->unsignedBigInteger('created_by')->nullable();    // merchant_users.id
            $table->timestamp('sent_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(0);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'created_at']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('payment_link_id')->nullable()->after('terminal_id')->constrained();
            $table->timestamp('receipt_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_link_id');
            $table->dropColumn('receipt_sent_at');
        });
        Schema::dropIfExists('payment_links');
    }
};
