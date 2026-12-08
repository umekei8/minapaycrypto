<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 請求書決済: an invoice a merchant issues to its customer, paid in crypto on a public page.
        Schema::create('merchant_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('number', 16)->nullable();                // MP-INV-0001 per merchant, given when issued
            $table->string('token', 32)->nullable()->unique();       // random part of the public URL, given when issued
            $table->string('customer_name', 100);
            $table->string('honorific', 4);                          // 御中, 様
            $table->string('customer_contact', 60)->nullable();
            $table->string('customer_email', 254);
            $table->string('customer_address', 200)->nullable();
            $table->string('title', 100);
            $table->date('issued_on')->nullable();
            $table->date('due_on');
            $table->string('registration_number', 14)->nullable();  // T + 13 digits (qualified invoice issuer)
            $table->text('notes')->nullable();
            $table->string('price_mode', 8)->default('excl');        // excl: unit prices before tax, incl: tax included
            $table->json('lines');                                   // [{description, quantity, unit_price, tax_rate}]
            $table->json('tax');                                     // {"10": {"base": .., "tax": ..}, ...}
            $table->unsignedInteger('subtotal_jpy');
            $table->unsignedInteger('total_jpy');
            $table->unsignedBigInteger('created_by')->nullable();    // merchant_users.id
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(0);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'number']);
            $table->index(['merchant_id', 'created_at']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('merchant_invoice_id')->nullable()->after('payment_link_id')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchant_invoice_id');
        });
        Schema::dropIfExists('merchant_invoices');
    }
};
