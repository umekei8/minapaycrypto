<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // HTMLタグ決済: a fixed-price button a merchant pastes into its own site.
        Schema::create('payment_buttons', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->unique();                 // btn_XXXXXXXXXX, public (in the pasted code)
            $table->foreignId('merchant_id')->constrained();
            $table->string('title', 100);
            $table->unsignedInteger('amount_jpy');
            $table->string('display', 8)->default('modal');         // modal, page
            $table->string('return_url', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();   // merchant_users.id
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'created_at']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('payment_button_id')->nullable()->after('merchant_invoice_id')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_button_id');
        });
        Schema::dropIfExists('payment_buttons');
    }
};
